"""Subscription lifecycle from Google Play purchases.

Rules
* Every purchase token is re-verified with Google; the app's claim is never trusted.
* A purchase is bound to the account that made it: the app passes `obfuscatedAccountId = account_id_for(user)`
  to the Play billing flow, and the server rejects tokens whose id does not match (stops token sharing/replay).
* Entitlement follows Google's state: ACTIVE and IN_GRACE_PERIOD (and CANCELED until expiry) grant the plan;
  ON_HOLD, PAUSED, EXPIRED, PENDING do not — the user falls back to the Free plan.
* Upgrades/downgrades (`linkedPurchaseToken`) replace the previous subscription.
* Payments are recorded once per Google order id; refunds (voided purchases) revoke access.
"""
from __future__ import annotations

import hashlib
import hmac
import json
import logging
import uuid
from datetime import UTC, datetime, timedelta

from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.billing.google_play import GooglePlayClient, PlayError, PlaySubscription
from app.core import crypto
from app.core.config import get_settings
from app.core.errors import AppError, Conflict, Forbidden
from app.core.security import hash_token
from app.models import Notification, Payment, Plan, ProviderCredential, Subscription, User
from app.services.audit import audit
from app.services.plans import assign_free_plan, current_subscription

log = logging.getLogger("pocketpc.billing")
CURRENT = ("active", "trialing", "past_due")

_client_override: GooglePlayClient | None = None


def set_client_override(c: GooglePlayClient | None) -> None:
    global _client_override
    _client_override = c


def account_id_for(user_id: uuid.UUID) -> str:
    """Stable, unguessable 64-char id given to Google Play as obfuscatedAccountId."""
    key = get_settings().jwt_secret.encode()
    return hmac.new(key, b"play-account:" + str(user_id).encode(), hashlib.sha256).hexdigest()


async def play_client(db: AsyncSession) -> GooglePlayClient | None:
    if _client_override is not None:
        return _client_override
    cred = (await db.execute(select(ProviderCredential).where(ProviderCredential.provider == "google_play",
                                                              ProviderCredential.is_active.is_(True)))).scalar_one_or_none()
    if cred is None:
        return None
    sec = crypto.decrypt_json(cred.encrypted_payload)
    try:
        sa = json.loads(sec["service_account_json"])
    except (KeyError, ValueError) as e:
        raise PlayError("Stored Google service account JSON is invalid") from e
    return GooglePlayClient(sa, (cred.config or {}).get("package_name") or "com.pocketpc.app")


async def close_client(c: GooglePlayClient) -> None:
    if c is not _client_override:
        await c.close()


def _now() -> datetime:
    return datetime.now(UTC)


async def _end(db: AsyncSession, sub: Subscription, status: str) -> None:
    sub.status = status
    sub.current_period_end = min(sub.current_period_end or _now(), _now())
    await db.flush()


async def _ensure_free(db: AsyncSession, user_id: uuid.UUID) -> None:
    if await current_subscription(db, user_id) is None:
        await assign_free_plan(db, user_id)


async def apply_play_state(db: AsyncSession, user: User, token: str, ps: PlaySubscription, *, request=None) -> Subscription | None:
    """Make the database reflect Google's view of one purchase token."""
    if ps.obfuscated_account_id != account_id_for(user.id):
        await audit(db, "billing.play.account_mismatch", actor_user_id=user.id, success=False, request=request)
        raise Forbidden("This purchase belongs to a different Pocket PC account", code="purchase_account_mismatch")

    plan = (await db.execute(select(Plan).where(Plan.google_play_product_id == ps.product_id))).scalar_one_or_none()
    if plan is None:
        raise AppError(f"Unknown product '{ps.product_id}'", code="unknown_product", status_code=422)

    owner = (await db.execute(select(Subscription).where(Subscription.source == "google_play",
                                                         Subscription.external_ref == token)
                              .order_by(Subscription.created_at.desc()).limit(1))).scalar_one_or_none()
    if owner is not None and owner.user_id != user.id:
        raise Conflict("This purchase is already linked to another account", code="purchase_in_use")

    # Upgrade / downgrade / resubscribe: the previous token is superseded.
    if ps.linked_purchase_token:
        prev = (await db.execute(select(Subscription).where(Subscription.source == "google_play",
                                                            Subscription.external_ref == ps.linked_purchase_token,
                                                            Subscription.status.in_(CURRENT)))).scalar_one_or_none()
        if prev is not None and prev.user_id == user.id:
            await _end(db, prev, "canceled")

    current = await current_subscription(db, user.id)
    sub = owner
    if ps.grants_access:
        status = "past_due" if ps.state == "IN_GRACE_PERIOD" else "active"
        if current is not None and current is not sub:
            await _end(db, current, "canceled")
        if sub is None or sub.status not in CURRENT:
            sub = Subscription(user_id=user.id, plan_id=plan.id, status=status, current_period_start=_now(),
                               source="google_play", external_ref=token)
            db.add(sub)
        sub.plan_id, sub.status = plan.id, status
        sub.current_period_end = ps.expiry
        sub.cancel_at_period_end = ps.state == "CANCELED" or not ps.auto_renewing
        await db.flush()
        if ps.latest_order_id:
            exists = (await db.execute(select(Payment.id).where(Payment.provider == "google_play",
                                                                Payment.provider_order_id == ps.latest_order_id))).first()
            if exists is None:
                # The subscriptionsv2 resource carries no price; we record the plan's list price.
                db.add(Payment(user_id=user.id, subscription_id=sub.id, provider="google_play",
                               provider_order_id=ps.latest_order_id, purchase_token_hash=hash_token(token),
                               amount=plan.price_amount, currency=plan.currency, status="succeeded",
                               raw={"state": ps.state, "test": ps.test_purchase, "product": ps.product_id}))
                db.add(Notification(user_id=user.id, kind="subscription_active", title=f"{plan.name} is active",
                                    body=f"Thanks! Your plan is now {plan.name}."))
        await audit(db, "billing.play.sync", actor_user_id=user.id, target_type="subscription", target_id=sub.id,
                    request=request, details={"state": ps.state, "product": ps.product_id})
    else:
        if sub is not None and sub.status in CURRENT:
            await _end(db, sub, "expired")
            db.add(Notification(user_id=user.id, kind="subscription_ended", title="Your premium plan ended",
                                body="You're back on the Free plan. Your files and PC are kept."))
        await _ensure_free(db, user.id)
        await audit(db, "billing.play.sync", actor_user_id=user.id, target_type="subscription",
                    target_id=sub.id if sub else None, request=request, details={"state": ps.state, "no_access": True})
    await db.flush()
    return sub


async def verify_purchase(db: AsyncSession, user: User, token: str, product_id: str | None, *, request=None) -> Subscription | None:
    client = await play_client(db)
    if client is None:
        raise AppError("In-app purchases are not configured on this server", code="billing_unavailable", status_code=503)
    try:
        ps = await client.get_subscription(token)
        if product_id and ps.product_id != product_id:
            raise AppError("Purchase does not match the selected plan", code="product_mismatch", status_code=422)
        if ps.state == "PENDING":
            raise AppError("Your payment is still pending. We'll activate your plan when Google confirms it.",
                           code="payment_pending", status_code=202)
        sub = await apply_play_state(db, user, token, ps, request=request)
        if ps.grants_access and not ps.acknowledged:
            await db.commit()  # grant first, then acknowledge (Google refunds unacknowledged purchases after 3 days)
            await client.acknowledge(ps.product_id, token)
        return sub
    finally:
        await close_client(client)


async def handle_rtdn(db: AsyncSession, notification: dict) -> str:
    """Real-time developer notification: re-read the token from Google and sync."""
    sn = notification.get("subscriptionNotification")
    voided = notification.get("voidedPurchaseNotification")
    token = (sn or voided or {}).get("purchaseToken")
    if not token:
        return "ignored"
    sub = (await db.execute(select(Subscription).where(Subscription.source == "google_play", Subscription.external_ref == token)
                            .order_by(Subscription.created_at.desc()).limit(1))).scalar_one_or_none()
    if sub is None:
        return "unknown_token"  # purchase not yet verified by the app; it will be on next launch
    user = await db.get(User, sub.user_id)
    if voided:
        for p in (await db.execute(select(Payment).where(Payment.purchase_token_hash == hash_token(token)))).scalars():
            p.status = "refunded"
        if sub.status in CURRENT:
            await _end(db, sub, "expired")
        await _ensure_free(db, user.id)
        await audit(db, "billing.play.refund", actor_type="system", actor_user_id=user.id, target_type="subscription", target_id=sub.id)
        return "refunded"
    client = await play_client(db)
    if client is None:
        return "billing_unavailable"
    try:
        ps = await client.get_subscription(token)
        await apply_play_state(db, user, token, ps)
        return ps.state
    finally:
        await close_client(client)


async def expire_due_subscriptions(db: AsyncSession) -> int:
    """Expire time-limited subscriptions (admin grants, Play subs whose renewal never arrived)."""
    now = _now()
    due = (await db.execute(select(Subscription).where(Subscription.status.in_(CURRENT),
                                                       Subscription.current_period_end.is_not(None),
                                                       Subscription.current_period_end < now - timedelta(hours=1))))\
        .scalars().all()
    client = None
    n = 0
    try:
        for sub in due:
            user = await db.get(User, sub.user_id)
            if sub.source == "google_play" and sub.external_ref:
                client = client or await play_client(db)
                if client is not None:
                    try:
                        await apply_play_state(db, user, sub.external_ref, await client.get_subscription(sub.external_ref))
                        n += 1
                        continue
                    except PlayError as e:
                        log.warning("play resync failed: %s", e)
                        if sub.current_period_end > now - timedelta(days=1):
                            continue  # give Google a day before expiring on our own
            await _end(db, sub, "expired")
            db.add(Notification(user_id=user.id, kind="subscription_ended", title="Your plan ended",
                                body="You're back on the Free plan. Your files and PC are kept."))
            await _ensure_free(db, user.id)
            n += 1
    finally:
        if client is not None:
            await close_client(client)
    return n
