"""Small HTTP client for the store's api.php (standard library only)."""
from __future__ import annotations

import io
import json
import mimetypes
import uuid
import urllib.error
import urllib.request
from pathlib import Path
from typing import Any

from . import __version__
from .config import load_connection

MAX_UPLOAD_BYTES = 4_500_000  # stores usually allow 5 MB per photo


class StoreError(Exception):
    """A readable error from the store (shown to the owner through Claude)."""


class StoreClient:
    def __init__(self, store_url: str | None = None, token: str | None = None, timeout: float = 90):
        if store_url is None or token is None:
            c = load_connection()
            store_url, token = c["store_url"], c["token"]
        self.base = store_url
        self.token = token
        self.timeout = timeout

    # ------------------------------------------------------------ transport
    def _headers(self, ctype: str | None = None) -> dict:
        h = {"Authorization": f"Bearer {self.token}", "X-Zavi-Token": self.token, "Accept": "application/json",
             "User-Agent": f"zavi-collection-mcp/{__version__}"}
        if ctype:
            h["Content-Type"] = ctype
        return h

    def _send(self, req: urllib.request.Request) -> dict:
        try:
            with urllib.request.urlopen(req, timeout=self.timeout) as r:
                body = r.read()
        except urllib.error.HTTPError as e:
            body = e.read()
            try:
                data = json.loads(body)
            except json.JSONDecodeError:
                raise StoreError(f"The store answered HTTP {e.code}. Check the store address in connect.bat "
                                 f"(it should open your shop's home page) and that api.php was uploaded.") from None
            raise StoreError(data.get("error") or f"HTTP {e.code}") from None
        except urllib.error.URLError as e:
            raise StoreError(f"Could not reach the store at {self.base} ({e.reason}). Check your internet connection and the store address.") from None
        try:
            data = json.loads(body)
        except json.JSONDecodeError:
            raise StoreError("The store did not answer with data. Make sure api.php is uploaded and the store address is correct.") from None
        if not data.get("ok"):
            raise StoreError(data.get("error") or "The store refused the request.")
        return data

    def call(self, action: str, **params: Any) -> dict:
        body = json.dumps({"action": action, **params}).encode("utf-8")
        return self._send(urllib.request.Request(self.base + "api.php", data=body, method="POST", headers=self._headers("application/json")))

    def upload(self, product_id: int, path: Path, data: bytes | None = None, filename: str | None = None) -> dict:
        data = data if data is not None else path.read_bytes()
        filename = filename or path.name
        boundary = "zavi" + uuid.uuid4().hex
        mime = mimetypes.guess_type(filename)[0] or "image/jpeg"
        buf = io.BytesIO()
        for k, v in (("action", "image_upload"), ("id", str(product_id))):
            buf.write(f"--{boundary}\r\nContent-Disposition: form-data; name=\"{k}\"\r\n\r\n{v}\r\n".encode())
        buf.write(f"--{boundary}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"{filename}\"\r\nContent-Type: {mime}\r\n\r\n".encode())
        buf.write(data)
        buf.write(f"\r\n--{boundary}--\r\n".encode())
        req = urllib.request.Request(self.base + "api.php", data=buf.getvalue(), method="POST", headers=self._headers(f"multipart/form-data; boundary={boundary}"))
        return self._send(req)

    def download(self, url: str, limit: int = 15_000_000) -> bytes:
        req = urllib.request.Request(url, headers={"User-Agent": f"zavi-collection-mcp/{__version__}"})
        try:
            with urllib.request.urlopen(req, timeout=self.timeout) as r:
                return r.read(limit)
        except urllib.error.URLError as e:
            raise StoreError(f"Could not download {url} ({getattr(e, 'reason', e)}).") from None
