from __future__ import annotations

import uuid
from collections.abc import Callable

import jwt
from fastapi import Depends
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.errors import Forbidden, Unauthorized
from app.core.security import decode_access_token
from app.db.session import get_db
from app.models import User

bearer = HTTPBearer(auto_error=False)


async def get_current_user(
    creds: HTTPAuthorizationCredentials | None = Depends(bearer),
    db: AsyncSession = Depends(get_db),
) -> User:
    if creds is None or creds.scheme.lower() != "bearer":
        raise Unauthorized("Missing bearer token", code="missing_token")
    try:
        payload = decode_access_token(creds.credentials)
    except jwt.ExpiredSignatureError as e:
        raise Unauthorized("Access token expired", code="token_expired") from e
    except jwt.PyJWTError as e:
        raise Unauthorized("Invalid access token", code="invalid_token") from e
    user = await db.get(User, uuid.UUID(payload["sub"]))
    if user is None or user.status != "active":
        raise Unauthorized("Account not active", code="account_inactive")
    return user


# Role hierarchy: a higher role implies the permissions of lower ones, except "finance"
# which is a side role with billing visibility only.
ROLE_RANK = {"support": 1, "finance": 1, "admin": 2, "superadmin": 3}


def require_role(*roles: str) -> Callable:
    """Allow if the user's admin role is in `roles`, or is admin/superadmin outranking all of them."""

    async def _dep(user: User = Depends(get_current_user)) -> User:
        admin = user.admin
        if admin is None or not admin.is_active:
            raise Forbidden("Administrator access required", code="admin_required")
        if admin.role in roles or ROLE_RANK.get(admin.role, 0) > max(ROLE_RANK.get(r, 0) for r in roles):
            return user
        raise Forbidden("Insufficient role", code="insufficient_role")

    return _dep
