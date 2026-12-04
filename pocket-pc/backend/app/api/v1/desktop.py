"""Remote desktop: one-time connection tokens and the authenticated Guacamole WebSocket tunnel.

Flow: the app calls POST /desktop/token (bearer auth) and gets a random token valid for one use within
DESKTOP_TOKEN_TTL_SECONDS. It opens WSS /desktop/tunnel?token=… with subprotocol "guacamole". The API
consumes the token, connects to guacd on the private network, completes the RDP handshake with the
session's Fernet-encrypted credentials (which never leave the server), then relays Guacamole instructions
both ways until either side closes or the PC session stops.
"""
from __future__ import annotations

import asyncio
import json
import logging
import uuid
from datetime import UTC, datetime

from fastapi import APIRouter, Depends, Request, WebSocket, WebSocketDisconnect
from pydantic import BaseModel, Field
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.core import crypto
from app.core.config import get_settings
from app.core.errors import AppError, Conflict
from app.core.rate_limit import get_redis, limiter
from app.core.security import new_opaque_token
from app.db.session import get_db, get_sessionmaker
from app.models import CloudInstance, PcSession, User
from app.models.compute import ACTIVE_SESSION_STATES
from app.services.audit import audit
from app.services.devices import PROFILES
from app.services.guac import GuacProtocolError, InstructionStream, RdpParams, connect_rdp, encode, parse_one

log = logging.getLogger("pocketpc.desktop")
router = APIRouter(prefix="/desktop", tags=["desktop"])

CONNECTABLE = ("ready", "connected")


class TokenRequest(BaseModel):
    width: int = Field(ge=320, le=7680, description="Client viewport width in device pixels")
    height: int = Field(ge=240, le=4320)
    dpi: int = Field(default=96, ge=48, le=480)
    mode: str | None = Field(default=None, pattern=r"^(auto|basic|balanced|high)$")
    audio: bool = True


class TokenResponse(BaseModel):
    token: str
    expires_in: int
    tunnel_path: str
    session_id: uuid.UUID
    width: int
    height: int
    dpi: int
    mode: str
    max_width: int   # mode's resolution cap (landscape); the client keeps resizes within it
    max_height: int


def fit_resolution(width: int, height: int, mode: str) -> tuple[int, int]:
    """Scale the requested viewport down to the mode's maximum, keeping aspect ratio; even dimensions."""
    p = PROFILES[mode]
    landscape = width >= height
    max_w, max_h = (p.max_width, p.max_height) if landscape else (p.max_height, p.max_width)
    scale = min(1.0, max_w / width, max_h / height)
    return max(320, int(width * scale) // 2 * 2), max(240, int(height * scale) // 2 * 2)


@router.post("/token", response_model=TokenResponse, dependencies=[Depends(limiter("desktop:token", "rate_limit_auth"))])
async def create_token(body: TokenRequest, request: Request, user: User = Depends(get_current_user),
                       db: AsyncSession = Depends(get_db)) -> TokenResponse:
    s = get_settings()
    session = (await db.execute(select(PcSession).where(PcSession.user_id == user.id,
                                                        PcSession.state.in_(ACTIVE_SESSION_STATES)))).unique().scalar_one_or_none()
    if session is None or session.state not in CONNECTABLE:
        raise Conflict("Your PC is not ready yet", code="not_ready")
    inst = await db.get(CloudInstance, session.instance_id) if session.instance_id else None
    if inst is None or not inst.rdp_credentials_enc or not inst.private_ip:
        raise AppError("Remote desktop is not available for this machine", code="desktop_unavailable", status_code=409)

    mode = body.mode or session.performance_mode or (user.profile.performance_mode if user.profile else "auto")
    if mode == "auto":
        mode = "balanced"
    w, h = fit_resolution(body.width, body.height, mode)
    token = new_opaque_token()
    payload = {"user_id": str(user.id), "session_id": str(session.id), "instance_id": str(inst.id),
               "width": w, "height": h, "dpi": body.dpi, "mode": mode, "audio": body.audio}
    await get_redis().set(f"desk:{token}", json.dumps(payload), ex=s.desktop_token_ttl_seconds)
    await audit(db, "desktop.token", actor_user_id=user.id, target_type="session", target_id=session.id, request=request,
                details={"mode": mode, "width": w, "height": h})
    return TokenResponse(token=token, expires_in=s.desktop_token_ttl_seconds, tunnel_path="/api/v1/desktop/tunnel",
                         session_id=session.id, width=w, height=h, dpi=body.dpi, mode=mode,
                         max_width=PROFILES[mode].max_width, max_height=PROFILES[mode].max_height)


async def _consume_token(token: str) -> dict | None:
    if not token or len(token) > 200:
        return None
    raw = await get_redis().getdel(f"desk:{token}")
    return json.loads(raw) if raw else None


async def _load_target(claims: dict) -> tuple[RdpParams, str] | None:
    """Re-validate the session at connect time and build guacd parameters."""
    s = get_settings()
    async with get_sessionmaker()() as db:
        session = await db.get(PcSession, uuid.UUID(claims["session_id"]))
        inst = await db.get(CloudInstance, uuid.UUID(claims["instance_id"]))
        if (session is None or inst is None or session.state not in CONNECTABLE or str(session.user_id) != claims["user_id"]
                or inst.user_id != session.user_id or not inst.rdp_credentials_enc or not inst.private_ip):
            return None
        creds = crypto.decrypt_json(inst.rdp_credentials_enc)
        depth = PROFILES[claims["mode"]].color_depth
        from app.services.files import user_root

        # The user's Pocket PC Files folder appears inside Windows as a drive named "Pocket PC".
        # Transfers go through the file manager API (quota-checked, recorded); guacd's own in-stream
        # upload/download is disabled.
        drive = {"enable-drive": "true", "drive-name": "Pocket PC", "drive-path": str(user_root(session.user_id)),
                 "create-drive-path": "true", "disable-download": "true", "disable-upload": "true"}
        return RdpParams(hostname=inst.private_ip, port=s.rdp_port, username=creds["username"], password=creds["password"],
                         width=claims["width"], height=claims["height"], dpi=claims["dpi"], color_depth=depth,
                         security=s.rdp_security, audio=claims.get("audio", True), extra=drive), claims["session_id"]


TUNNEL_KEY_TTL = 30  # seconds; refreshed by the watchdog, so a crashed server's tunnels expire quickly


def _tunnel_key(session_id: str, tunnel_id: str) -> str:
    return f"desk:live:{session_id}:{tunnel_id}"


async def live_tunnels(session_id: str) -> int:
    return len([k async for k in get_redis().scan_iter(match=f"desk:live:{session_id}:*", count=100)])


async def _set_connected(session_id: str, connected: bool) -> None:
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession).where(PcSession.id == uuid.UUID(session_id))
                              .with_for_update(of=PcSession))).unique().scalar_one_or_none()
        if s is None:
            return
        now = datetime.now(UTC)
        if connected and s.state == "ready":
            s.state, s.status_message = "connected", "Connected"
            s.connected_at = s.connected_at or now
        elif not connected and s.state == "connected":
            s.state, s.status_message = "ready", "Your PC is ready"
        s.last_activity_at = now
        await db.commit()


async def _session_still_active(session_id: str) -> bool:
    async with get_sessionmaker()() as db:
        s = await db.get(PcSession, uuid.UUID(session_id))
        return s is not None and s.state in CONNECTABLE


@router.websocket("/tunnel")
async def tunnel(ws: WebSocket, token: str = "") -> None:
    s = get_settings()
    claims = await _consume_token(token)
    if claims is None:
        await ws.close(code=4401, reason="invalid or expired token")
        return
    target = await _load_target(claims)
    if target is None:
        await ws.close(code=4409, reason="pc not ready")
        return
    params, session_id = target
    await ws.accept(subprotocol="guacamole" if "guacamole" in ws.scope.get("subprotocols", []) else None)

    try:
        guacd = await connect_rdp(s.guacd_host, s.guacd_port, params)
    except (OSError, asyncio.TimeoutError, GuacProtocolError) as e:
        log.warning("guacd connect failed: %s", e)
        # Guacamole status 0x0201 UPSTREAM_UNAVAILABLE, then close.
        await ws.send_text(encode("error", "Remote desktop gateway unavailable", "513"))
        await ws.close(code=1011)
        return

    tunnel_id = uuid.uuid4().hex
    redis = get_redis()

    async def upstream() -> None:  # guacd -> client
        while True:
            data = await guacd.reader.read(65536)
            if not data:
                return
            ins = guacd.stream.feed(data)
            if ins:
                await ws.send_text("".join(raw for _, raw in ins))

    async def downstream() -> None:  # client -> guacd
        while True:
            msg = await ws.receive_text()
            pos, out = 0, []
            while pos < len(msg):
                parsed = parse_one(msg, pos)
                if parsed is None:
                    raise GuacProtocolError("incomplete instruction from client")
                elements, nxt = parsed
                if elements[0] == "":  # tunnel-internal (ping): answer locally, never forward
                    if len(elements) >= 2 and elements[1] == "ping":
                        await ws.send_text(encode(*elements))
                else:
                    out.append(msg[pos:nxt])
                pos = nxt
            if out:
                await guacd.send_raw("".join(out))

    async def watchdog() -> None:  # end the stream when the PC session stops (user, quota, idle, admin)
        while True:
            await asyncio.sleep(10)
            await redis.expire(_tunnel_key(session_id, tunnel_id), TUNNEL_KEY_TTL)
            if not await _session_still_active(session_id):
                await ws.send_text(encode("error", "Your PC session has ended", "521"))
                return

    tasks: list[asyncio.Task] = []
    try:
        await redis.set(_tunnel_key(session_id, tunnel_id), "1", ex=TUNNEL_KEY_TTL)
        await _set_connected(session_id, True)
        # First instruction tells guacamole-common-js the tunnel UUID and opens the tunnel.
        await ws.send_text(encode("", guacd.connection_id or str(uuid.uuid4())))
        for _, raw in guacd.pending:
            await ws.send_text(raw)
        tasks = [asyncio.create_task(t()) for t in (upstream, downstream, watchdog)]
        done, _ = await asyncio.wait(tasks, return_when=asyncio.FIRST_COMPLETED)
        for t in done:
            exc = t.exception()
            if exc and not isinstance(exc, (WebSocketDisconnect, ConnectionError)):
                log.info("tunnel ended: %r", exc)
    finally:
        for t in tasks:
            t.cancel()
        await guacd.close()
        # Release the session first: nothing below may prevent it from returning to "ready".
        try:
            await redis.delete(_tunnel_key(session_id, tunnel_id))
            if await live_tunnels(session_id) == 0:
                await _set_connected(session_id, False)
        finally:
            try:
                await ws.close()
            except (RuntimeError, WebSocketDisconnect):
                pass  # the client already went away (Starlette ≥1.0 raises WebSocketDisconnect here)
