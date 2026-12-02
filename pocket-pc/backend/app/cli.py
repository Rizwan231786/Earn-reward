"""Operational CLI.

    python -m app.cli seed-plans
    python -m app.cli create-admin --email ops@example.com --role superadmin
      (password is read interactively or from POCKETPC_ADMIN_PASSWORD; never passed as an argument)
"""
from __future__ import annotations

import argparse
import asyncio
import getpass
import os
import sys

from app.db.session import dispose_engine, get_sessionmaker
from app.models import AdminUser, Profile, User
from app.core.security import hash_password
from app.services.auth_service import get_user_by_email
from app.services.plans import assign_free_plan, seed_default_plans


async def _seed() -> None:
    async with get_sessionmaker()() as db:
        n = await seed_default_plans(db)
        await db.commit()
    print(f"seeded {n} plan(s)")


async def _create_admin(email: str, role: str) -> None:
    password = os.environ.get("POCKETPC_ADMIN_PASSWORD") or getpass.getpass("Admin password: ")
    if len(password) < 12:
        sys.exit("password must be at least 12 characters")
    async with get_sessionmaker()() as db:
        user = await get_user_by_email(db, email)
        if user is None:
            user = User(email=email.lower(), password_hash=hash_password(password), email_verified=True)
            user.profile = Profile(display_name=email.split("@")[0])
            db.add(user)
            await db.flush()
            await assign_free_plan(db, user.id)
        else:
            user.password_hash = hash_password(password)  # re-running create-admin resets the password
            user.status = "active"
        await db.refresh(user, ["admin"])
        if user.admin:
            user.admin.role, user.admin.is_active = role, True
        else:
            db.add(AdminUser(user_id=user.id, role=role))
        await db.commit()
    print(f"admin {email} has role {role}")


def main() -> None:
    p = argparse.ArgumentParser(prog="app.cli")
    sub = p.add_subparsers(dest="cmd", required=True)
    sub.add_parser("seed-plans")
    a = sub.add_parser("create-admin")
    a.add_argument("--email", required=True)
    a.add_argument("--role", default="superadmin", choices=["superadmin", "admin", "support", "finance"])
    args = p.parse_args()

    async def run() -> None:
        try:
            if args.cmd == "seed-plans":
                await _seed()
            else:
                await _create_admin(args.email, args.role)
        finally:
            await dispose_engine()

    asyncio.run(run())


if __name__ == "__main__":
    main()
