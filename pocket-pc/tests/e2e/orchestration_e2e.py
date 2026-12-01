"""End-to-end START -> READY -> STOP through real processes (uvicorn + Celery worker/beat + Postgres + Redis).

    API=http://localhost:8000 ADMIN_EMAIL=... ADMIN_PASSWORD=... python3 tests/e2e/orchestration_e2e.py

With CLOUD_PROVIDER=dev this exercises the labelled development provider (no Windows involved).
With CLOUD_PROVIDER=azure and valid credentials it creates/starts/deallocates a real Azure VM (costs money).
"""
import json
import os
import sys
import time
import urllib.error
import urllib.request

B = os.environ.get("API", "http://localhost:8000")


def call(m, p, body=None, tok=None):
    req = urllib.request.Request(B + p, method=m, data=json.dumps(body).encode() if body is not None else None,
                                 headers={"content-type": "application/json", **({"authorization": "Bearer " + tok} if tok else {})})
    try:
        with urllib.request.urlopen(req) as r:
            return r.status, json.loads(r.read() or b"null")
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"null")


def main():
    _, a = call("POST", "/api/v1/auth/login", {"email": os.environ["ADMIN_EMAIL"], "password": os.environ["ADMIN_PASSWORD"]})
    call("PATCH", "/api/v1/admin/settings", {"provisioning_enabled": True}, a["tokens"]["access_token"])
    email = f"e2e-{int(time.time())}@example.com"
    _, u = call("POST", "/api/v1/auth/register", {"email": email, "password": "E2e-User-Pass-1", "display_name": "E2E", "accept_terms": True})
    t = u["tokens"]["access_token"]
    code, s = call("POST", "/api/v1/pc/start", {}, t)
    assert code == 202, (code, s)
    seen, st = [], None
    for _ in range(int(os.environ.get("TIMEOUT", "120"))):
        st = call("GET", "/api/v1/pc/status", None, t)[1]
        cur = st["active_session"]["state"] if st["active_session"] else None
        if not seen or seen[-1] != cur:
            seen.append(cur)
        if cur in ("ready", "failed", None) and len(seen) > 1:
            break
        time.sleep(1)
    print("states:", " -> ".join(map(str, seen)))
    assert seen[-1] == "ready", st
    print("instance:", st["instance"]["state"], "|", st["instance"]["os_image"], "| simulated =", st["instance"]["is_simulated"])
    assert st["instance"]["state"] == "running"
    code, s = call("POST", "/api/v1/pc/stop", None, t)
    assert code == 202, (code, s)
    for _ in range(int(os.environ.get("TIMEOUT", "120"))):
        st = call("GET", "/api/v1/pc/status", None, t)[1]
        if st["active_session"] is None:
            break
        time.sleep(1)
    print("after stop: session =", st["active_session"], "| instance =", st["instance"]["state"])
    assert st["active_session"] is None and st["instance"]["state"] == "stopped"
    hist = call("GET", "/api/v1/me/sessions", None, t)[1]["items"][0]
    print("history:", hist["state"], hist["stop_reason"])
    print("ORCHESTRATION E2E: PASS")


if __name__ == "__main__":
    try:
        main()
    except AssertionError as e:
        print("ORCHESTRATION E2E: FAIL", e)
        sys.exit(1)
