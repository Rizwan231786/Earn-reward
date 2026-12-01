"""Google Play billing against an in-process fake of Google's OAuth + Android Publisher APIs."""
from __future__ import annotations

import base64
import json
from datetime import UTC, datetime, timedelta
from urllib.parse import parse_qs

import httpx
import jwt
import pytest
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from sqlalchemy import select

from app.billing.google_play import GooglePlayClient
from app.db.session import get_sessionmaker
from app.models import Notification, Payment, Subscription, User
from app.services import billing
from tests.conftest import auth, make_admin, register

KEY = rsa.generate_private_key(public_exponent=65537, key_size=2048)
PEM = KEY.private_bytes(serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()).decode()
SA = {"type": "service_account", "client_email": "billing@pocketpc.iam.gserviceaccount.com", "private_key": PEM,
      "private_key_id": "k1", "token_uri": "https://oauth2.googleapis.com/token"}


class FakeGoogle:
    def __init__(self):
        self.subs: dict[str, dict] = {}
        self.acks: list[str] = []
        self.token_calls = 0

    def put(self, token, *, state="ACTIVE", product="pocketpc_premium_8", account=None, order="GPA.1", days=30,
            linked=None, ack=False, auto=True):
        self.subs[token] = {
            "kind": "androidpublisher#subscriptionPurchaseV2", "subscriptionState": f"SUBSCRIPTION_STATE_{state}",
            "latestOrderId": order, "acknowledgementState": "ACKNOWLEDGEMENT_STATE_" + ("ACKNOWLEDGED" if ack else "PENDING"),
            "externalAccountIdentifiers": {"obfuscatedExternalAccountId": account} if account else {},
            "lineItems": [{"productId": product, "expiryTime": (datetime.now(UTC) + timedelta(days=days)).isoformat().replace("+00:00", "Z"),
                           "autoRenewingPlan": {"autoRenewEnabled": auto}}],
            **({"linkedPurchaseToken": linked} if linked else {}),
        }

    def handler(self, req: httpx.Request) -> httpx.Response:
        if req.url.host == "oauth2.googleapis.com":
            form = {k: v[0] for k, v in parse_qs(req.content.decode()).items()}
            claims = jwt.decode(form["assertion"], KEY.public_key(), algorithms=["RS256"], audience=SA["token_uri"])
            assert claims["iss"] == SA["client_email"] and claims["scope"].endswith("/androidpublisher")
            self.token_calls += 1
            return httpx.Response(200, json={"access_token": "gtok", "expires_in": 3600})
        assert req.headers["authorization"] == "Bearer gtok"
        path = req.url.path
        assert path.startswith("/androidpublisher/v3/applications/com.pocketpc.app/purchases/")
        if req.method == "POST" and path.endswith(":acknowledge"):
            self.acks.append(path.split("/tokens/")[1].removesuffix(":acknowledge"))
            return httpx.Response(204)
        token = path.rsplit("/", 1)[1]
        if token not in self.subs:
            return httpx.Response(404, json={"error": {"message": "not found"}})
        return httpx.Response(200, json=self.subs[token])


@pytest.fixture
def google():
    g = FakeGoogle()
    client = GooglePlayClient(SA, "com.pocketpc.app", client=httpx.AsyncClient(transport=httpx.MockTransport(g.handler)))
    billing.set_client_override(client)
    yield g
    billing.set_client_override(None)


async def _user(client, email="alice@example.com"):
    u = await register(client, email=email)
    h = auth(u["tokens"])
    acct = (await client.get("/api/v1/billing/account-id", headers=h)).json()["obfuscated_account_id"]
    return h, acct


async def _plan(client, h):
    return (await client.get("/api/v1/me/subscription", headers=h)).json()


async def test_account_id_is_stable_and_private(client):
    h, acct = await _user(client)
    assert len(acct) == 64 and acct == (await client.get("/api/v1/billing/account-id", headers=h)).json()["obfuscated_account_id"]
    async with get_sessionmaker()() as db:
        uid = (await db.execute(select(User.id))).scalar_one()
    assert str(uid).replace("-", "") not in acct


async def test_verify_active_purchase_upgrades_and_acknowledges(client, google):
    h, acct = await _user(client)
    google.put("tok-aaaaaaaaaa", account=acct)
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-aaaaaaaaaa", "product_id": "pocketpc_premium_8"}, headers=h)
    assert r.status_code == 200, r.text
    sub = r.json()
    assert sub["plan"]["code"] == "premium_8" and sub["source"] == "google_play" and sub["status"] == "active"
    assert google.acks == ["tok-aaaaaaaaaa"]
    async with get_sessionmaker()() as db:
        subs = (await db.execute(select(Subscription).order_by(Subscription.created_at))).scalars().all()
        assert [s.status for s in subs] == ["canceled", "active"]  # free replaced
        pay = (await db.execute(select(Payment))).scalar_one()
        assert pay.provider_order_id == "GPA.1" and pay.status == "succeeded" and "tok-" not in (pay.purchase_token_hash or "")
        assert (await db.execute(select(Notification.kind))).scalars().all() == ["subscription_active"]
    # Verifying again is idempotent: no duplicate payment, no second ack.
    google.subs["tok-aaaaaaaaaa"]["acknowledgementState"] = "ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED"
    await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-aaaaaaaaaa"}, headers=h)
    async with get_sessionmaker()() as db:
        assert len((await db.execute(select(Payment))).scalars().all()) == 1
    assert google.acks == ["tok-aaaaaaaaaa"]
    # Premium limits apply immediately.
    assert (await client.get("/api/v1/me/usage", headers=h)).json()["daily_limit_minutes"] == 240


async def test_purchase_from_another_account_is_rejected(client, google):
    h, _ = await _user(client)
    _, other = await _user(client, "bob@example.com")
    google.put("tok-stolen-1234", account=other)
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-stolen-1234"}, headers=h)
    assert r.status_code == 403 and r.json()["error"]["code"] == "purchase_account_mismatch"
    google.put("tok-noacct-1234", account=None)
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-noacct-1234"}, headers=h)
    assert r.status_code == 403
    assert (await _plan(client, h))["plan"]["code"] == "free"


async def test_invalid_pending_and_mismatched_products(client, google):
    h, acct = await _user(client)
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-unknown-99"}, headers=h)
    assert r.status_code == 422 and r.json()["error"]["code"] == "purchase_invalid"
    google.put("tok-pending-01", account=acct, state="PENDING")
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-pending-01"}, headers=h)
    assert r.status_code == 202 and r.json()["error"]["code"] == "payment_pending"
    google.put("tok-prod-0001", account=acct, product="pocketpc_premium_16")
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-prod-0001", "product_id": "pocketpc_premium_8"}, headers=h)
    assert r.status_code == 422 and r.json()["error"]["code"] == "product_mismatch"
    google.put("tok-weird-001", account=acct, product="some_other_app_sku")
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-weird-001"}, headers=h)
    assert r.status_code == 422 and r.json()["error"]["code"] == "unknown_product"
    assert google.acks == []


async def test_upgrade_via_linked_token(client, google):
    h, acct = await _user(client)
    google.put("tok-eight-0001", account=acct, order="GPA.8")
    await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-eight-0001"}, headers=h)
    google.put("tok-sixteen-01", account=acct, product="pocketpc_premium_16", order="GPA.16", linked="tok-eight-0001")
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-sixteen-01"}, headers=h)
    assert r.json()["plan"]["code"] == "premium_16"
    async with get_sessionmaker()() as db:
        current = (await db.execute(select(Subscription).where(Subscription.status.in_(("active", "past_due"))))).scalars().all()
        assert len(current) == 1


async def _rtdn(client, settings, monkeypatch, note, token=None):
    monkeypatch.setattr(settings, "play_rtdn_secret", "s" * 32)
    body = {"message": {"data": base64.b64encode(json.dumps(note).encode()).decode(), "messageId": "1"}, "subscription": "x"}
    return await client.post(f"/api/v1/billing/google-play/rtdn?token={token or 's' * 32}", json=body)


async def test_rtdn_lifecycle(client, google, settings, monkeypatch):
    h, acct = await _user(client)
    google.put("tok-life-0001", account=acct)
    await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-life-0001"}, headers=h)
    note = lambda t: {"packageName": "com.pocketpc.app", "subscriptionNotification": {"notificationType": t, "purchaseToken": "tok-life-0001"}}  # noqa: E731

    assert (await _rtdn(client, settings, monkeypatch, note(3), token="wrong" * 6)).status_code == 401

    google.put("tok-life-0001", account=acct, state="IN_GRACE_PERIOD", ack=True)
    assert (await _rtdn(client, settings, monkeypatch, note(6))).status_code == 204
    s = await _plan(client, h)
    assert s["plan"]["code"] == "premium_8" and s["status"] == "past_due"  # grace keeps access

    google.put("tok-life-0001", account=acct, state="CANCELED", auto=False, ack=True)
    await _rtdn(client, settings, monkeypatch, note(3))
    s = await _plan(client, h)
    assert s["plan"]["code"] == "premium_8" and s["cancel_at_period_end"] is True  # access until expiry

    google.put("tok-life-0001", account=acct, state="EXPIRED", days=-1, ack=True)
    await _rtdn(client, settings, monkeypatch, note(13))
    assert (await _plan(client, h))["plan"]["code"] == "free"


async def test_rtdn_refund_revokes_access(client, google, settings, monkeypatch):
    h, acct = await _user(client)
    google.put("tok-refund-01", account=acct)
    await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-refund-01"}, headers=h)
    r = await _rtdn(client, settings, monkeypatch, {"packageName": "com.pocketpc.app",
                                                    "voidedPurchaseNotification": {"purchaseToken": "tok-refund-01", "orderId": "GPA.1"}})
    assert r.status_code == 204
    assert (await _plan(client, h))["plan"]["code"] == "free"
    async with get_sessionmaker()() as db:
        assert (await db.execute(select(Payment.status))).scalar_one() == "refunded"


async def test_billing_unavailable_without_credentials(client):
    h, _ = await _user(client)
    r = await client.post("/api/v1/billing/google-play/verify", json={"purchase_token": "tok-anything-1"}, headers=h)
    assert r.status_code == 503 and r.json()["error"]["code"] == "billing_unavailable"


async def test_admin_grant_expires_back_to_free(client):
    admin = await make_admin(client)
    h, _ = await _user(client)
    uid = (await client.get("/api/v1/me", headers=h)).json()["id"]
    await client.post(f"/api/v1/admin/users/{uid}/plan", json={"plan_code": "premium_16", "reason": "trial", "period_days": 7},
                      headers=auth(admin["tokens"]))
    async with get_sessionmaker()() as db:
        sub = (await db.execute(select(Subscription).where(Subscription.status == "active", Subscription.source == "admin"))).scalar_one()
        sub.current_period_end = datetime.now(UTC) - timedelta(hours=2)
        await db.commit()
    async with get_sessionmaker()() as db:
        assert await billing.expire_due_subscriptions(db) == 1
        await db.commit()
    assert (await _plan(client, h))["plan"]["code"] == "free"


async def test_google_play_credential_validation(client, google):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    r = await client.post("/api/v1/admin/provider-credentials", headers=ah, json={
        "provider": "google_play", "label": "play", "config": {"package_name": "com.pocketpc.app"},
        "secrets": {"service_account_json": json.dumps({**SA, "private_key": "not-a-key"})}})
    assert r.status_code == 201 and "PRIVATE" not in r.text
    r = await client.post(f"/api/v1/admin/provider-credentials/{r.json()['id']}/validate", headers=ah)
    assert r.status_code == 200 and r.json()["last_validation_error"]
