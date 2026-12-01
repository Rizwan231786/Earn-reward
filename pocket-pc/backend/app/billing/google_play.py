"""Google Play Billing server-side verification (Android Publisher API v3).

* Authenticates with a Google service account (JWT bearer grant, RS256), scope `androidpublisher`.
* Reads subscriptions with `purchases.subscriptionsv2.get` — the purchase token from the app is never trusted
  on its own: the server asks Google for the authoritative state.
* Acknowledges new purchases (`purchases.subscriptions.acknowledge`), otherwise Google refunds them after 3 days.

The service account JSON is stored Fernet-encrypted as a `provider_credentials` row (provider "google_play",
config `{"package_name": "com.pocketpc.app"}`), entered by a superadmin in the admin panel.
"""
from __future__ import annotations

import json
import time
from dataclasses import dataclass
from datetime import UTC, datetime
from urllib.parse import quote

import httpx
import jwt

SCOPE = "https://www.googleapis.com/auth/androidpublisher"
API = "https://androidpublisher.googleapis.com/androidpublisher/v3"


class PlayError(Exception):
    """Permanent problem (bad token, unknown product, misconfiguration)."""


class PlayTransientError(PlayError):
    """Google unavailable / throttled: retry later."""


@dataclass(frozen=True)
class PlaySubscription:
    state: str  # SUBSCRIPTION_STATE_* without prefix, e.g. "ACTIVE"
    product_id: str
    expiry: datetime | None
    auto_renewing: bool
    acknowledged: bool
    obfuscated_account_id: str | None
    latest_order_id: str | None
    linked_purchase_token: str | None
    test_purchase: bool
    raw: dict

    @property
    def grants_access(self) -> bool:
        # Google: users keep entitlement while ACTIVE, IN_GRACE_PERIOD, or CANCELED until expiry.
        if self.state in ("ACTIVE", "IN_GRACE_PERIOD"):
            return True
        if self.state == "CANCELED" and self.expiry and self.expiry > datetime.now(UTC):
            return True
        return False


def _parse_time(v: str | None) -> datetime | None:
    if not v:
        return None
    return datetime.fromisoformat(v.replace("Z", "+00:00"))


class GooglePlayClient:
    def __init__(self, service_account: dict, package_name: str, *, client: httpx.AsyncClient | None = None):
        for k in ("client_email", "private_key", "token_uri"):
            if not service_account.get(k):
                raise PlayError(f"Service account JSON is missing '{k}'")
        self.sa = service_account
        self.package = package_name
        self._http = client or httpx.AsyncClient(timeout=20.0)
        self._token: str | None = None
        self._exp = 0.0

    async def close(self) -> None:
        await self._http.aclose()

    async def _access_token(self) -> str:
        if self._token and time.time() < self._exp - 60:
            return self._token
        now = int(time.time())
        try:
            assertion = jwt.encode(
                {"iss": self.sa["client_email"], "scope": SCOPE, "aud": self.sa["token_uri"], "iat": now, "exp": now + 3600},
                self.sa["private_key"], algorithm="RS256",
                headers={"kid": self.sa.get("private_key_id")} if self.sa.get("private_key_id") else None,
            )
        except (jwt.PyJWTError, ValueError, TypeError) as e:
            raise PlayError("Service account private key is invalid") from e
        try:
            r = await self._http.post(self.sa["token_uri"], data={
                "grant_type": "urn:ietf:params:oauth:grant-type:jwt-bearer", "assertion": assertion})
        except httpx.HTTPError as e:
            raise PlayTransientError("Google sign-in unreachable") from e
        if r.status_code != 200:
            raise PlayError(f"Google service account rejected ({r.status_code})")
        body = r.json()
        self._token, self._exp = body["access_token"], time.time() + int(body.get("expires_in", 3600))
        return self._token

    async def _call(self, method: str, url: str, json_body: dict | None = None) -> dict:
        try:
            r = await self._http.request(method, url, json=json_body,
                                         headers={"Authorization": f"Bearer {await self._access_token()}"})
        except httpx.HTTPError as e:
            raise PlayTransientError("Google Play API unreachable") from e
        if r.status_code in (429, 500, 502, 503, 504):
            raise PlayTransientError(f"Google Play API busy ({r.status_code})")
        if r.status_code in (400, 404, 410):
            raise PlayError("Purchase not found or token invalid")
        if r.status_code >= 300:
            try:
                msg = r.json().get("error", {}).get("message", "")
            except ValueError:
                msg = ""
            raise PlayError(f"Google Play API error {r.status_code}: {msg[:200]}")
        return r.json() if r.content else {}

    async def validate(self) -> None:
        """Proves the credential works: obtains a token for the androidpublisher scope."""
        self._token = None
        await self._access_token()

    async def get_subscription(self, purchase_token: str) -> PlaySubscription:
        url = f"{API}/applications/{quote(self.package)}/purchases/subscriptionsv2/tokens/{quote(purchase_token, safe='')}"
        d = await self._call("GET", url)
        items = d.get("lineItems") or [{}]
        item = max(items, key=lambda i: i.get("expiryTime", ""))
        state = (d.get("subscriptionState") or "SUBSCRIPTION_STATE_UNSPECIFIED").removeprefix("SUBSCRIPTION_STATE_")
        return PlaySubscription(
            state=state,
            product_id=item.get("productId", ""),
            expiry=_parse_time(item.get("expiryTime")),
            auto_renewing=bool((item.get("autoRenewingPlan") or {}).get("autoRenewEnabled")),
            acknowledged=d.get("acknowledgementState") == "ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED",
            obfuscated_account_id=(d.get("externalAccountIdentifiers") or {}).get("obfuscatedExternalAccountId"),
            latest_order_id=d.get("latestOrderId"),
            linked_purchase_token=d.get("linkedPurchaseToken"),
            test_purchase="testPurchase" in d,
            raw=d,
        )

    async def acknowledge(self, product_id: str, purchase_token: str) -> None:
        url = (f"{API}/applications/{quote(self.package)}/purchases/subscriptions/{quote(product_id)}"
               f"/tokens/{quote(purchase_token, safe='')}:acknowledge")
        await self._call("POST", url, {})


def parse_rtdn(push_body: dict) -> dict | None:
    """Decode a Pub/Sub push envelope carrying a Real-time Developer Notification."""
    import base64

    data = ((push_body or {}).get("message") or {}).get("data")
    if not data:
        return None
    try:
        return json.loads(base64.b64decode(data))
    except (ValueError, TypeError):
        return None
