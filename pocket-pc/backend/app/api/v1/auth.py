from __future__ import annotations

from fastapi import APIRouter, Depends, Request, Response, status
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.core.rate_limit import limiter
from app.db.session import get_db
from app.models import User
from app.schemas.auth import (AuthResponse, LoginRequest, RefreshRequest, RegisterRequest, ResetConfirm, ResetRequest,
                              TokenPair, UserOut)
from app.services import auth_service
from app.services.audit import audit

router = APIRouter(prefix="/auth", tags=["auth"])


def user_out(user: User) -> UserOut:
    out = UserOut.model_validate(user)
    out.admin_role = user.admin.role if user.admin and user.admin.is_active else None
    return out


@router.post("/register", response_model=AuthResponse, status_code=status.HTTP_201_CREATED,
             dependencies=[Depends(limiter("auth:register", "rate_limit_auth"))])
async def register(body: RegisterRequest, request: Request, db: AsyncSession = Depends(get_db)) -> AuthResponse:
    user = await auth_service.register(db, email=body.email, password=body.password,
                                       display_name=body.display_name, request=request)
    tokens = await auth_service.issue_tokens(db, user, request=request)
    return AuthResponse(user=user_out(user), tokens=tokens)


@router.post("/login", response_model=AuthResponse, dependencies=[Depends(limiter("auth:login", "rate_limit_auth"))])
async def login(body: LoginRequest, request: Request, db: AsyncSession = Depends(get_db)) -> AuthResponse:
    try:
        user = await auth_service.authenticate(db, email=body.email, password=body.password, request=request)
    except Exception:
        # Persist failed-attempt counters and audit rows before propagating.
        await db.commit()
        raise
    device_id = await auth_service.device_for_installation(db, user.id, body.installation_id)
    tokens = await auth_service.issue_tokens(db, user, request=request, device_id=device_id)
    return AuthResponse(user=user_out(user), tokens=tokens)


@router.post("/refresh", response_model=TokenPair, dependencies=[Depends(limiter("auth:refresh", "rate_limit_auth"))])
async def refresh(body: RefreshRequest, request: Request, db: AsyncSession = Depends(get_db)) -> TokenPair:
    _, tokens = await auth_service.rotate_refresh(db, body.refresh_token, request=request)
    return tokens


@router.post("/logout", status_code=status.HTTP_204_NO_CONTENT, response_class=Response, response_model=None)
async def logout(body: RefreshRequest, request: Request, user: User = Depends(get_current_user),
                 db: AsyncSession = Depends(get_db)) -> None:
    await auth_service.logout(db, body.refresh_token, user.id)
    await audit(db, "auth.logout", actor_user_id=user.id, request=request)


@router.post("/logout-all", status_code=status.HTTP_204_NO_CONTENT, response_class=Response, response_model=None)
async def logout_all(request: Request, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)) -> None:
    await auth_service.logout_all(db, user.id)
    await audit(db, "auth.logout_all", actor_user_id=user.id, request=request)


@router.post("/password-reset/request", status_code=202, response_model=dict,
             dependencies=[Depends(limiter("auth:reset", "rate_limit_auth"))])
async def password_reset_request(body: ResetRequest, request: Request, db: AsyncSession = Depends(get_db)) -> dict:
    from app.services.accounts import request_reset

    await request_reset(db, body.email, request)
    return {"message": "If an account exists for that email, we've sent a 6-digit code."}


@router.post("/password-reset/confirm", status_code=204, response_class=Response, response_model=None,
             dependencies=[Depends(limiter("auth:reset-confirm", "rate_limit_auth"))])
async def password_reset_confirm(body: ResetConfirm, request: Request, db: AsyncSession = Depends(get_db)) -> None:
    from app.services.accounts import confirm_reset

    await confirm_reset(db, body.email, body.code, body.new_password, request)
