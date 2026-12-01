"""Device capability analysis → recommended streaming mode.

Note: the phone's hardware never becomes the cloud PC's CPU/RAM. This only decides how
heavy a *stream* the phone can comfortably decode and display.
"""
from __future__ import annotations

from dataclasses import dataclass


@dataclass(frozen=True)
class StreamProfile:
    mode: str
    max_width: int
    max_height: int
    color_depth: int
    image_quality: str  # guacd "image" hints: png / jpeg / webp
    target_kbps: int


PROFILES = {
    "basic": StreamProfile("basic", 1280, 720, 16, "jpeg", 1500),
    "balanced": StreamProfile("balanced", 1600, 900, 24, "webp", 4000),
    "high": StreamProfile("high", 1920, 1080, 32, "webp", 8000),
}


def recommend_mode(*, total_ram_mb: int | None, cpu_cores: int | None, android_sdk: int | None,
                   cpu_abi: str | None, screen_width: int | None, screen_height: int | None,
                   video_codecs: list[str] | None) -> str:
    score = 0
    if total_ram_mb:
        score += 2 if total_ram_mb >= 6000 else 1 if total_ram_mb >= 3500 else 0
    if cpu_cores:
        score += 2 if cpu_cores >= 8 else 1 if cpu_cores >= 6 else 0
    if android_sdk:
        score += 1 if android_sdk >= 29 else 0
    if cpu_abi and "64" in cpu_abi:
        score += 1
    if video_codecs and any("hevc" in c.lower() or "av1" in c.lower() for c in video_codecs):
        score += 1
    if screen_width and screen_height and max(screen_width, screen_height) < 1280:
        score = min(score, 3)
    if score >= 6:
        return "high"
    if score >= 3:
        return "balanced"
    return "basic"


def adapt_for_network(mode: str, *, downlink_kbps: int | None, rtt_ms: int | None) -> str:
    """Downgrade the device's recommended mode when the measured network can't sustain it."""
    order = ["basic", "balanced", "high"]
    idx = order.index(mode)
    if downlink_kbps is not None:
        while idx > 0 and PROFILES[order[idx]].target_kbps > downlink_kbps * 0.7:
            idx -= 1
    if rtt_ms is not None and rtt_ms > 150:
        idx = min(idx, 1)
    if rtt_ms is not None and rtt_ms > 300:
        idx = 0
    return order[idx]
