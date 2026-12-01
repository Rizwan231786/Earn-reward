"""Google Play subscriptions: purchase verification and real-time developer notifications (RTDN)."""
from __future__ import annotations

import hmac

from fastapi import APIRouter, Depends, Query, Request, Response
from pydantic import BaseModel, Field
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.billing.google_play import PlayError, PlayTransientError, parse_rtdn
from app.core.config import get_settings
from app.core.errors import AppError, Unauthorized
from app.core.rate_limit import limiter
from app.db.session import get_db
from app.models import User
from app.schemas.account import SubscriptionOut
from app.services import billing
from app.services.plans import current_subscription

router = APIRouter(prefix="/billing", tags=["billing"])


class AccountIdOut(BaseModel):
    obfuscated_account_id: str


class VerifyIn(BaseModel):
    purchase_token: str = Field(min_length=10, max_length=4096)
    product_id: str | None = Field(default=None, max_length=120)


@router.get("/account-id", response_model=AccountIdOut)
async def account_id(user: User = Depends(get_current_user)):
    """Passed by the app to BillingFlowParams.setObfuscatedAccountId so purchases are bound to this account."""
    return {"obfuscated_account_id": billing.account_id_for(user.id)}


@router.post("/google-play/verify", response_model=SubscriptionOut,
             dependencies=[Depends(limiter("billing:verify", "rate_limit_auth"))])
async def verify(body: VerifyIn, request: Request, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    try:
        await billing.verify_purchase(db, user, body.purchase_token, body.product_id, request=request)
    except PlayTransientError as e:
        raise AppError("Google Play is not responding. Your purchase is safe; we'll retry.", code="play_unavailable",
                       status_code=503) from e
    except PlayError as e:
        raise AppError(str(e), code="purchase_invalid", status_code=422) from e
    return await current_subscription(db, user.id)


@router.post("/google-play/rtdn", status_code=204, response_class=Response, response_model=None)
async def rtdn(request: Request, token: str = Query(default="", max_length=200), db: AsyncSession = Depends(get_db)) -> None:
    """Pub/Sub push endpoint. Configure the push URL as …/rtdn?token=<PLAY_RTDN_SECRET>."""
    secret = get_settings().play_rtdn_secret
    if len(secret) < 24 or not hmac.compare_digest(token, secret):
        raise Unauthorized("Invalid notification token", code="invalid_rtdn_token")
    note = parse_rtdn(await request.json())
    if not note:
        return None  # acknowledge malformed messages so Pub/Sub stops redelivering them
    try:
        await billing.handle_rtdn(db, note)
    except PlayTransientError as e:
        # Non-2xx makes Pub/Sub retry later.
        raise AppError("Google Play unavailable", code="play_unavailable", status_code=503) from e
    except (PlayError, AppError):
        return None  # permanent problem with this token; don't redeliver forever
    return None
