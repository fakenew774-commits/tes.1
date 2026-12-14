import json
import math
import re
from datetime import datetime, timedelta, timezone
from typing import TypedDict


DEVICE_ID_PATTERN = re.compile(r"^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$")
NUMERIC_RANGES = {
    "voltage": (0.0, 300.0),
    "current": (0.0, 1000.0),
    "power": (0.0, 99_999_999.99),
    "energy_kwh": (0.0, 999_999_999.999),
}


class TelemetryValidationError(ValueError):
    pass


class Telemetry(TypedDict):
    device_id: str
    voltage: float
    current: float
    power: float
    energy_kwh: float
    timestamp: datetime


def parse_telemetry(
    payload: bytes | str,
    *,
    now: datetime | None = None,
    max_clock_skew_seconds: int = 30,
) -> Telemetry:
    if not isinstance(payload, (bytes, str)):
        raise TelemetryValidationError("Payload must be UTF-8 JSON text.")
    try:
        data = json.loads(payload)
    except (UnicodeDecodeError, json.JSONDecodeError) as error:
        raise TelemetryValidationError("Payload must be valid UTF-8 JSON.") from error
    if not isinstance(data, dict):
        raise TelemetryValidationError("Payload must be a JSON object.")

    device_id = data.get("device_id")
    if not isinstance(device_id, str) or not DEVICE_ID_PATTERN.fullmatch(device_id):
        raise TelemetryValidationError("device_id must be a valid 1-50 character identifier.")

    measurements: dict[str, float] = {}
    for field, (minimum, maximum) in NUMERIC_RANGES.items():
        value = data.get(field)
        if isinstance(value, bool) or not isinstance(value, (int, float)):
            raise TelemetryValidationError(f"{field} must be a number.")
        numeric_value = float(value)
        if not math.isfinite(numeric_value) or not minimum <= numeric_value <= maximum:
            raise TelemetryValidationError(f"{field} is outside the supported range.")
        measurements[field] = numeric_value

    timestamp = data.get("timestamp")
    try:
        timestamp_utc = parse_utc_timestamp(
            timestamp,
            now=now,
            max_clock_skew_seconds=max_clock_skew_seconds,
        )
    except ValueError as error:
        raise TelemetryValidationError(str(error)) from error

    return {
        "device_id": device_id,
        "voltage": measurements["voltage"],
        "current": measurements["current"],
        "power": measurements["power"],
        "energy_kwh": measurements["energy_kwh"],
        "timestamp": timestamp_utc,
    }


def topic_matches_device(topic: str, device_id: str, topic_template: str) -> bool:
    return topic_matches_identifier(topic, device_id, topic_template, "device_id")


def parse_utc_timestamp(
    value: object,
    *,
    now: datetime | None = None,
    max_clock_skew_seconds: int = 30,
) -> datetime:
    if not isinstance(value, str) or not re.fullmatch(
        r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})",
        value,
    ):
        raise ValueError("timestamp must be ISO 8601 and include a timezone.")
    try:
        parsed_timestamp = datetime.fromisoformat(
            value[:-1] + "+00:00" if value.endswith("Z") else value
        )
    except ValueError as error:
        raise ValueError("timestamp must be a valid ISO 8601 timestamp.") from error

    timestamp_utc = parsed_timestamp.astimezone(timezone.utc)
    current_time = now or datetime.now(timezone.utc)
    if current_time.tzinfo is None or current_time.utcoffset() is None:
        raise ValueError("now must include a timezone.")
    if max_clock_skew_seconds < 0:
        raise ValueError("max_clock_skew_seconds cannot be negative.")
    if timestamp_utc > current_time.astimezone(timezone.utc) + timedelta(
        seconds=max_clock_skew_seconds
    ):
        raise ValueError("timestamp is too far in the future.")
    return timestamp_utc


def topic_matches_identifier(
    topic: str,
    identifier: str,
    topic_template: str,
    placeholder: str,
) -> bool:
    return topic == topic_template.format(**{placeholder: identifier})


def topic_identifier(
    topic: str,
    topic_template: str,
    placeholder: str,
) -> str | None:
    marker = "{" + placeholder + "}"
    prefix, suffix = topic_template.split(marker)
    if not topic.startswith(prefix) or not topic.endswith(suffix):
        return None
    end = len(topic) - len(suffix) if suffix else len(topic)
    identifier = topic[len(prefix):end]
    if "/" in identifier or not DEVICE_ID_PATTERN.fullmatch(identifier):
        return None
    return identifier
