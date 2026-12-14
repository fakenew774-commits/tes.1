import json
import logging
from dataclasses import dataclass
from datetime import datetime

import pymysql

from common.telemetry import parse_utc_timestamp


logger = logging.getLogger(__name__)
ACTIVE_COMMAND_STATUSES = {"pending", "sent", "timed_out"}


class DeviceAcknowledgementValidationError(ValueError):
    pass


@dataclass(frozen=True)
class DeviceAcknowledgement:
    command_id: int
    action: str
    status: str
    timestamp: datetime
    message: str | None


def parse_device_acknowledgement(
    payload: bytes | str,
    *,
    now: datetime | None = None,
    max_clock_skew_seconds: int = 30,
) -> DeviceAcknowledgement:
    if not isinstance(payload, (bytes, str)):
        raise DeviceAcknowledgementValidationError("ACK must be UTF-8 JSON text.")
    try:
        data = json.loads(payload)
    except (UnicodeDecodeError, json.JSONDecodeError) as error:
        raise DeviceAcknowledgementValidationError("ACK must be valid UTF-8 JSON.") from error
    if not isinstance(data, dict):
        raise DeviceAcknowledgementValidationError("ACK must be a JSON object.")

    command_id = data.get("command_id")
    if isinstance(command_id, bool) or not isinstance(command_id, int) or command_id < 1:
        raise DeviceAcknowledgementValidationError("command_id must be a positive integer.")

    action = data.get("action")
    if not isinstance(action, str) or action not in {"on", "off"}:
        raise DeviceAcknowledgementValidationError("action must be on or off.")

    status = data.get("status")
    if not isinstance(status, str) or status not in {"applied", "rejected"}:
        raise DeviceAcknowledgementValidationError("status must be applied or rejected.")

    message = data.get("message")
    if message is not None and not isinstance(message, str):
        raise DeviceAcknowledgementValidationError("message must be a string when provided.")

    try:
        timestamp = parse_utc_timestamp(
            data.get("timestamp"),
            now=now,
            max_clock_skew_seconds=max_clock_skew_seconds,
        )
    except ValueError as error:
        raise DeviceAcknowledgementValidationError(str(error)) from error

    return DeviceAcknowledgement(
        command_id=command_id,
        action=action,
        status=status,
        timestamp=timestamp,
        message=message.strip()[:500] if message and message.strip() else None,
    )


def record_device_acknowledgement(
    connection: pymysql.Connection,
    device_code: str,
    acknowledgement: DeviceAcknowledgement,
) -> str:
    connection.begin()
    try:
        with connection.cursor() as cursor:
            cursor.execute(
                """SELECT c.device_id, d.code, c.action, c.status
                   FROM device_commands c
                   JOIN devices d ON d.id = c.device_id
                   WHERE c.id = %s
                   FOR UPDATE""",
                (acknowledgement.command_id,),
            )
            command = cursor.fetchone()
            if not command:
                connection.rollback()
                return "unknown_command"

            device_id, expected_device_code, expected_action, current_status = command
            if expected_device_code != device_code or expected_action != acknowledgement.action:
                connection.rollback()
                return "mismatch"
            if current_status not in ACTIVE_COMMAND_STATUSES:
                connection.rollback()
                return "duplicate"

            if acknowledgement.status == "applied":
                cursor.execute(
                    """UPDATE device_commands
                       SET status = 'confirmed', acknowledged_at = NOW(),
                           failure_reason = NULL, updated_at = NOW()
                       WHERE id = %s AND status IN ('pending', 'sent', 'timed_out')""",
                    (acknowledgement.command_id,),
                )
                cursor.execute(
                    "UPDATE devices SET is_on = %s, state_confirmed_at = NOW(), updated_at = NOW() WHERE id = %s",
                    (1 if acknowledgement.action == "on" else 0, device_id),
                )
                cursor.execute(
                    """UPDATE mitigation_actions
                       SET status = CASE
                           WHEN status = 'pending' THEN 'executed'
                           ELSE 'restored'
                       END, updated_at = NOW()
                       WHERE device_command_id = %s AND status IN ('pending', 'restoring')""",
                    (acknowledgement.command_id,),
                )
                outcome = "confirmed"
            else:
                failure_reason = acknowledgement.message or "Perangkat menolak perintah."
                cursor.execute(
                    """UPDATE device_commands
                       SET status = 'failed', acknowledged_at = NOW(),
                           failure_reason = %s, updated_at = NOW()
                       WHERE id = %s AND status IN ('pending', 'sent', 'timed_out')""",
                    (failure_reason, acknowledgement.command_id),
                )
                cursor.execute(
                    """UPDATE mitigation_actions
                       SET status = 'failed', updated_at = NOW()
                       WHERE device_command_id = %s AND status IN ('pending', 'restoring')""",
                    (acknowledgement.command_id,),
                )
                cursor.execute(
                    """INSERT INTO alerts
                           (device_code, category, level, message, created_at, updated_at)
                       VALUES (%s, 'KENDALI', 'danger', %s, NOW(), NOW())""",
                    (
                        device_code,
                        f"Perintah #{acknowledgement.command_id} ditolak perangkat: {failure_reason}",
                    ),
                )
                outcome = "failed"

        connection.commit()
        return outcome
    except pymysql.MySQLError:
        try:
            connection.rollback()
        except pymysql.MySQLError:
            logger.exception("Could not roll back failed device acknowledgement transaction.")
        raise
