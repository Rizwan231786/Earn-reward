"""Concurrency/latency test against a running API.

    API=http://localhost:8000 USERS=50 SECONDS=20 python3 tests/load/load_test.py

Phase 1: USERS register concurrently (Argon2id hashing — the CPU-heavy path).
Phase 2: for SECONDS, every user polls GET /api/v1/pc/status (what the dashboard does) while a burst of logins runs,
showing whether password hashing stalls other requests.
"""
import asyncio
import os
import statistics
import time
import uuid

import httpx

API = os.environ.get("API", "http://localhost:8000")
USERS = int(os.environ.get("USERS", "50"))
SECONDS = float(os.environ.get("SECONDS", "20"))
PASSWORD = "Load-Test-Pass-123"


def pct(xs, p):
    xs = sorted(xs)
    return xs[min(len(xs) - 1, int(len(xs) * p / 100))] * 1000 if xs else float("nan")


def report(name, lat, errors, wall):
    print(f"{name:<28} n={len(lat):>6}  rps={len(lat) / wall:>7.1f}  p50={pct(lat, 50):>7.1f}ms  "
          f"p95={pct(lat, 95):>7.1f}ms  p99={pct(lat, 99):>7.1f}ms  max={max(lat) * 1000 if lat else 0:>7.1f}ms  errors={errors}")


async def main():
    limits = httpx.Limits(max_connections=USERS * 2, max_keepalive_connections=USERS * 2)
    async with httpx.AsyncClient(base_url=API, timeout=60, limits=limits) as c:
        run = uuid.uuid4().hex[:8]
        emails = [f"load-{run}-{i}@example.com" for i in range(USERS)]

        lat, err = [], 0
        t0 = time.perf_counter()

        async def reg(e):
            nonlocal err
            s = time.perf_counter()
            r = await c.post("/api/v1/auth/register", json={"email": e, "password": PASSWORD, "display_name": "Load", "accept_terms": True})
            lat.append(time.perf_counter() - s)
            if r.status_code != 201:
                err += 1
                return None
            return r.json()["tokens"]["access_token"]

        tokens = [t for t in await asyncio.gather(*(reg(e) for e in emails)) if t]
        report("register (Argon2id)", lat, err, time.perf_counter() - t0)

        status_lat, status_err, login_lat, login_err = [], 0, [], 0
        stop = time.perf_counter() + SECONDS

        async def poller(tok):
            nonlocal status_err
            while time.perf_counter() < stop:
                s = time.perf_counter()
                r = await c.get("/api/v1/pc/status", headers={"Authorization": f"Bearer {tok}"})
                status_lat.append(time.perf_counter() - s)
                if r.status_code != 200:
                    status_err += 1
                await asyncio.sleep(0.2)

        async def logins():
            nonlocal login_err
            i = 0
            while time.perf_counter() < stop:
                s = time.perf_counter()
                r = await c.post("/api/v1/auth/login", json={"email": emails[i % len(emails)], "password": PASSWORD})
                login_lat.append(time.perf_counter() - s)
                if r.status_code != 200:
                    login_err += 1
                i += 1

        t1 = time.perf_counter()
        await asyncio.gather(*(poller(t) for t in tokens), *(logins() for _ in range(int(os.environ.get("LOGIN_LOOPS", "4")))))
        wall = time.perf_counter() - t1
        report("GET /pc/status (polling)", status_lat, status_err, wall)
        report("POST /auth/login (x4 loops)", login_lat, login_err, wall)


asyncio.run(main())
