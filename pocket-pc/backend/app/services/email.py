"""Outgoing email over SMTP (STARTTLS). In development without SMTP, the message is logged, clearly labelled."""
from __future__ import annotations

import asyncio
import logging
import smtplib
import ssl
from email.message import EmailMessage

from app.core.config import get_settings
from app.core.errors import AppError

log = logging.getLogger("pocketpc.email")


def _send_sync(msg: EmailMessage) -> None:
    s = get_settings()
    with smtplib.SMTP(s.smtp_host, s.smtp_port, timeout=20) as smtp:
        if s.smtp_starttls:
            smtp.starttls(context=ssl.create_default_context())
        if s.smtp_username:
            smtp.login(s.smtp_username, s.smtp_password)
        smtp.send_message(msg)


def email_configured() -> bool:
    return bool(get_settings().smtp_host)


async def send_email(to: str, subject: str, body: str) -> None:
    s = get_settings()
    if not s.smtp_host:
        if s.environment == "production":
            raise AppError("Email is not configured on this server", code="email_unavailable", status_code=503)
        log.warning("DEV EMAIL (SMTP not configured, not sent) to=%s subject=%s\n%s", to, subject, body)
        return
    msg = EmailMessage()
    msg["From"], msg["To"], msg["Subject"] = s.smtp_from, to, subject
    msg.set_content(body)
    try:
        await asyncio.to_thread(_send_sync, msg)
    except (OSError, smtplib.SMTPException) as e:
        log.error("email send failed: %s", type(e).__name__)
        raise AppError("We couldn't send the email right now. Please try again shortly.", code="email_failed",
                       status_code=503) from e
