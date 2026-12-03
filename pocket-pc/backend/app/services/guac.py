"""Guacamole protocol helpers and the guacd handshake.

Wire format: each instruction is a list of elements `LENGTH.VALUE` separated by `,` and terminated by `;`,
where LENGTH counts Unicode code points (https://guacamole.apache.org/doc/gug/guacamole-protocol.html).
"""
from __future__ import annotations

import asyncio
import codecs
from dataclasses import dataclass, field


class GuacProtocolError(Exception):
    pass


def encode(*elements: str | int) -> str:
    parts = []
    for e in elements:
        s = str(e)
        parts.append(f"{len(s)}.{s}")
    return ",".join(parts) + ";"


def parse_one(buf: str, pos: int = 0) -> tuple[list[str], int] | None:
    """Parse one instruction starting at `pos`. Returns (elements, next_pos) or None if incomplete."""
    elements: list[str] = []
    while True:
        dot = buf.find(".", pos)
        if dot == -1:
            if len(buf) - pos > 12:
                raise GuacProtocolError("element length too long")
            return None
        length_s = buf[pos:dot]
        if not length_s.isdigit():
            raise GuacProtocolError(f"invalid element length {length_s[:12]!r}")
        length = int(length_s)
        end = dot + 1 + length
        if end >= len(buf):
            return None
        elements.append(buf[dot + 1:end])
        term = buf[end]
        if term == ";":
            return elements, end + 1
        if term != ",":
            raise GuacProtocolError("invalid element terminator")
        pos = end + 1


@dataclass
class InstructionStream:
    """Incrementally splits a byte stream from guacd into complete instructions."""

    _decoder: codecs.IncrementalDecoder = field(default_factory=lambda: codecs.getincrementaldecoder("utf-8")())
    _buf: str = ""
    max_buffer: int = 8 * 1024 * 1024

    def feed(self, data: bytes) -> list[tuple[list[str], str]]:
        """Return complete instructions as (elements, raw_text)."""
        self._buf += self._decoder.decode(data)
        if len(self._buf) > self.max_buffer:
            raise GuacProtocolError("instruction too large")
        out = []
        pos = 0
        while pos < len(self._buf):
            parsed = parse_one(self._buf, pos)
            if parsed is None:
                break
            elements, nxt = parsed
            out.append((elements, self._buf[pos:nxt]))
            pos = nxt
        self._buf = self._buf[pos:]
        return out


@dataclass
class RdpParams:
    hostname: str
    port: int
    username: str
    password: str
    width: int
    height: int
    dpi: int
    color_depth: int
    security: str = "nla"
    audio: bool = True
    extra: dict[str, str] = field(default_factory=dict)

    def values(self) -> dict[str, str]:
        v = {
            "hostname": self.hostname,
            "port": str(self.port),
            "username": self.username,
            "password": self.password,
            "security": self.security,
            "ignore-cert": "true",  # private network; the VM's self-signed RDP cert
            "color-depth": str(self.color_depth),
            "resize-method": "display-update",
            "enable-wallpaper": "false",
            "enable-theming": "true",
            "enable-font-smoothing": "true",
            "enable-full-window-drag": "false",
            "enable-desktop-composition": "false",
            "enable-menu-animations": "false",
            "disable-audio": "false" if self.audio else "true",
            "enable-audio-input": "false",  # microphone stays off
            "server-layout": "en-us-qwerty",
            "normalize-clipboard": "windows",
            "timezone": "UTC",
        }
        v.update(self.extra)
        return v


class GuacdConnection:
    """A TCP connection to guacd after a completed handshake."""

    def __init__(self, reader: asyncio.StreamReader, writer: asyncio.StreamWriter, connection_id: str,
                 stream: InstructionStream, pending: list[tuple[list[str], str]]):
        self.reader, self.writer = reader, writer
        self.connection_id = connection_id
        self.stream = stream
        self.pending = pending  # instructions received right after `ready`

    async def send_raw(self, text: str) -> None:
        self.writer.write(text.encode("utf-8"))
        await self.writer.drain()

    async def close(self) -> None:
        try:
            self.writer.close()
            await self.writer.wait_closed()
        except (OSError, ConnectionError):
            pass


async def _read_instruction(reader: asyncio.StreamReader, stream: InstructionStream, queue: list) -> list[str]:
    while not queue:
        data = await reader.read(65536)
        if not data:
            raise GuacProtocolError("guacd closed the connection during handshake")
        queue.extend(stream.feed(data))
    return queue.pop(0)[0]


async def connect_rdp(host: str, port: int, params: RdpParams, *, timeout: float = 15.0) -> GuacdConnection:
    """Open guacd, select RDP, answer `args`, and wait for `ready`."""
    reader, writer = await asyncio.wait_for(asyncio.open_connection(host, port), timeout)
    stream = InstructionStream()
    queue: list = []

    async def send(*elements: str | int) -> None:
        writer.write(encode(*elements).encode("utf-8"))
        await writer.drain()

    try:
        await send("select", "rdp")
        args = await asyncio.wait_for(_read_instruction(reader, stream, queue), timeout)
        if not args or args[0] != "args":
            raise GuacProtocolError(f"expected args, got {args[:1]}")
        names = args[1:]
        await send("size", params.width, params.height, params.dpi)
        # PCM formats guacamole-common-js plays natively (Guacamole.RawAudioPlayer).
        await send("audio", *(("audio/L16", "audio/L8") if params.audio else ()))
        await send("video")
        await send("image", "image/png", "image/jpeg", "image/webp")
        if names and names[0].startswith("VERSION_"):
            await send("timezone", "UTC")
        values = params.values()
        reply = []
        for name in names:
            if name.startswith("VERSION_"):
                reply.append("VERSION_1_1_0" if name >= "VERSION_1_1_0" else name)
            elif name == "width":
                reply.append(str(params.width))
            elif name == "height":
                reply.append(str(params.height))
            elif name == "dpi":
                reply.append(str(params.dpi))
            else:
                reply.append(values.get(name, ""))
        await send("connect", *reply)
        while True:
            ins = await asyncio.wait_for(_read_instruction(reader, stream, queue), timeout)
            if ins[0] == "ready":
                return GuacdConnection(reader, writer, ins[1] if len(ins) > 1 else "", stream, queue)
            if ins[0] == "error":
                raise GuacProtocolError(f"guacd error: {ins[1] if len(ins) > 1 else ''}")
    except BaseException:
        writer.close()
        raise
