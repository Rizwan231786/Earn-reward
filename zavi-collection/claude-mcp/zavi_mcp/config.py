"""Where the connection details and the photo inbox live on this computer.

Home folder: %ZAVI_HOME% or  Documents/ZAVI_Store
  connection.json  {"store_url": "https://…/", "token": "zvc_…"}   (written by connect.bat)
  inbox/           put product photos here (one sub-folder per product is easiest)
  logs/zavi_mcp.log
"""
from __future__ import annotations

import json
import logging
import os
import stat
from pathlib import Path

IMAGE_EXT = {".jpg", ".jpeg", ".png", ".webp"}


def home() -> Path:
    h = os.environ.get("ZAVI_HOME")
    if h:
        return Path(h).expanduser()
    docs = Path.home() / "Documents"
    return (docs if docs.is_dir() else Path.home()) / "ZAVI_Store"


def inbox() -> Path:
    return home() / "inbox"


def ensure_dirs() -> None:
    for d in (home(), inbox(), home() / "logs"):
        d.mkdir(parents=True, exist_ok=True)


def setup_logging() -> logging.Logger:
    ensure_dirs()
    log = logging.getLogger("zavi_mcp")
    if not log.handlers:
        h = logging.FileHandler(home() / "logs" / "zavi_mcp.log", encoding="utf-8")
        h.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(message)s"))
        log.addHandler(h)
        log.setLevel(logging.INFO)
    return log


def connection_file() -> Path:
    return home() / "connection.json"


def load_connection() -> dict:
    url = os.environ.get("ZAVI_STORE_URL", "")
    tok = os.environ.get("ZAVI_STORE_TOKEN", "")
    f = connection_file()
    if f.exists() and (not url or not tok):
        try:
            data = json.loads(f.read_text(encoding="utf-8"))
            url = url or data.get("store_url", "")
            tok = tok or data.get("token", "")
        except (OSError, json.JSONDecodeError):
            pass
    if not url or not tok:
        raise ConnectionError("The store is not connected yet. Run connect.bat in the claude-mcp folder and paste your store "
                              "address and the token from Admin → Settings → Claude Desktop.")
    return {"store_url": normalise_url(url), "token": tok.strip()}


def save_connection(url: str, token: str) -> Path:
    ensure_dirs()
    f = connection_file()
    f.write_text(json.dumps({"store_url": normalise_url(url), "token": token.strip()}, indent=2), encoding="utf-8")
    try:
        os.chmod(f, stat.S_IRUSR | stat.S_IWUSR)
    except OSError:
        pass
    return f


def normalise_url(url: str) -> str:
    url = url.strip()
    for tail in ("admin.php", "index.php", "api.php"):
        if url.endswith(tail):
            url = url[: -len(tail)]
    if url and not url.startswith(("http://", "https://")):
        url = "https://" + url
    return url.rstrip("/") + "/"
