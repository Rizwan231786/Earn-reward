from __future__ import annotations

from contextlib import asynccontextmanager

from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from app.api.v1 import account, admin, agent, auth, billing, desktop, files, health, me, pc, plans
from app.core.config import get_settings
from app.core.errors import install_handlers
from app.core.rate_limit import close_redis
from app.db.session import dispose_engine


@asynccontextmanager
async def lifespan(_: FastAPI):
    yield
    await close_redis()
    await dispose_engine()


def create_app() -> FastAPI:
    s = get_settings()
    app = FastAPI(
        title=s.app_name,
        version="0.1.0",
        lifespan=lifespan,
        docs_url=None if s.environment == "production" else "/docs",
        redoc_url=None,
        openapi_url=None if s.environment == "production" else "/openapi.json",
    )
    if s.cors_origin_list:
        app.add_middleware(
            CORSMiddleware,
            allow_origins=s.cors_origin_list,
            allow_credentials=False,
            allow_methods=["GET", "POST", "PUT", "PATCH", "DELETE"],
            allow_headers=["Authorization", "Content-Type"],
        )

    @app.middleware("http")
    async def security_headers(request: Request, call_next):
        resp = await call_next(request)
        resp.headers.setdefault("X-Content-Type-Options", "nosniff")
        resp.headers.setdefault("X-Frame-Options", "DENY")
        resp.headers.setdefault("Referrer-Policy", "no-referrer")
        resp.headers.setdefault("Cache-Control", "no-store")
        return resp

    install_handlers(app)

    @app.exception_handler(RequestValidationError)
    async def _validation(_: Request, exc: RequestValidationError) -> JSONResponse:
        details = [{"field": ".".join(str(p) for p in e["loc"][1:]), "message": e["msg"]} for e in exc.errors()]
        return JSONResponse(status_code=422, content={"error": {"code": "validation_error",
                                                                "message": "Invalid request", "details": details}})

    app.include_router(health.router)
    api = "/api/v1"
    app.include_router(auth.router, prefix=api)
    app.include_router(me.router, prefix=api)
    app.include_router(plans.router, prefix=api)
    app.include_router(account.router, prefix=api)
    app.include_router(pc.router, prefix=api)
    app.include_router(admin.router, prefix=api)
    app.include_router(agent.router, prefix=api)
    app.include_router(desktop.router, prefix=api)
    app.include_router(files.router, prefix=api)
    app.include_router(billing.router, prefix=api)

    # Development convenience: serve the admin SPA from the API (nginx serves it in production).
    if s.admin_panel_dir and s.environment != "production":
        from fastapi.staticfiles import StaticFiles

        app.mount("/admin", StaticFiles(directory=s.admin_panel_dir, html=True), name="admin")
    return app


app = create_app()
