"""
Mesin mitigasi beban puncak.

Perintah pemutusan dan pemulihan baru dianggap berhasil setelah perangkat mengirim ACK.
Relay fisik belum terhubung; worker ini hanya mengantrekan perintah ke MQTT.
"""
import logging
import time
from datetime import datetime, timezone
from typing import Iterable

import pymysql

from common.database import connect_database, ensure_database_connection
from common.settings import configure_logging, load_settings


logger = logging.getLogger(__name__)
LATEST_DEVICE_READINGS_SQL = """
    SELECT latest.power, latest.recorded_at
    FROM devices d
    LEFT JOIN (
        SELECT reading.device_id, reading.power, reading.recorded_at
        FROM energy_readings reading
        JOIN (
            SELECT device_id, MAX(id) AS latest_id
            FROM energy_readings
            GROUP BY device_id
        ) latest_id ON latest_id.latest_id = reading.id
    ) latest ON latest.device_id = d.code
    ORDER BY d.code
"""

COUNTDOWN_S = 30
P2_SUSTAIN_S = 60
RESTORE_SUSTAIN_S = 300
RESTORE_STEP_S = 10
CANCEL_COOLDOWN_S = 120

database: pymysql.Connection | None = None
worker_settings = None
above_p3_since: float | None = None
above_p2_since: float | None = None
below_since: float | None = None
last_restore_at = 0.0


def sum_fresh_power(
    readings: Iterable[tuple[float | None, datetime | None]],
    now: datetime,
    stale_after_seconds: int,
) -> float | None:
    if now.tzinfo is None or now.utcoffset() is None or stale_after_seconds < 1:
        return None

    total = 0.0
    found = False
    for power, recorded_at in readings:
        if power is None or recorded_at is None:
            return None
        if recorded_at.tzinfo is None or recorded_at.utcoffset() is None:
            return None

        age_seconds = (now.astimezone(timezone.utc) - recorded_at.astimezone(timezone.utc)).total_seconds()
        if age_seconds < 0 or age_seconds > stale_after_seconds:
            return None

        total += float(power)
        found = True

    return total if found else None


def setting(key: str, default: str) -> str:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute("SELECT `value` FROM settings WHERE `key` = %s", (key,))
        row = cursor.fetchone()
    return row[0] if row else default


def num(key: str, default: float) -> float:
    return float(setting(key, str(default)))


def latched() -> bool:
    return setting("protection_state", "normal") == "latched"


def total_power() -> float | None:
    if database is None or worker_settings is None:
        raise RuntimeError("Mitigation worker is not initialized.")

    ensure_database_connection(database)
    with database.cursor() as cursor:
        cursor.execute(LATEST_DEVICE_READINGS_SQL)
        rows = cursor.fetchall()

    readings = []
    for power, recorded_at in rows:
        if recorded_at is not None and recorded_at.tzinfo is None:
            recorded_at = recorded_at.replace(tzinfo=timezone.utc)
        readings.append((float(power) if power is not None else None, recorded_at))

    return sum_fresh_power(
        readings,
        datetime.now(timezone.utc),
        worker_settings.telemetry_stale_after_seconds,
    )


def alert(device_code: str, category: str, level: str, message: str) -> None:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute(
            """INSERT INTO alerts
                   (device_code, category, level, message, created_at, updated_at)
               VALUES (%s, %s, %s, %s, UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
            (device_code, category, level, message),
        )
    logger.info("Alert %s for %s: %s", category, device_code, message)


def send_command(cursor, device_id: int, action: str) -> int:
    cursor.execute(
        """INSERT INTO device_commands
               (device_id, action, status, created_at, updated_at)
           VALUES (%s, %s, 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
        (device_id, action),
    )
    return int(cursor.lastrowid)


def start_countdown(stage: str, priority: int) -> None:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute(
            f"""SELECT d.id, d.name, d.code FROM devices d
                WHERE d.is_on = 1 AND d.priority = %s
                  AND d.id NOT IN (SELECT device_id FROM mitigation_actions WHERE status = 'countdown')
                  AND d.id NOT IN (
                        SELECT device_id FROM mitigation_actions
                        WHERE status = 'cancelled'
                          AND updated_at > UTC_TIMESTAMP() - INTERVAL {CANCEL_COOLDOWN_S} SECOND)""",
            (priority,),
        )
        devices = cursor.fetchall()

        for _device_id, name, code in devices:
            cursor.execute(
                f"""INSERT INTO mitigation_actions
                       (device_id, stage, status, due_at, created_at, updated_at)
                    VALUES (%s, %s, 'countdown',
                            DATE_ADD(UTC_TIMESTAMP(), INTERVAL {COUNTDOWN_S} SECOND),
                            UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
                (_device_id, stage),
            )
            alert(
                code,
                "MITIGASI",
                "warning",
                f"Beban puncak: {name} akan dimatikan dalam {COUNTDOWN_S} detik.",
            )


def cancel_countdowns(reason: str) -> None:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute(
            """UPDATE mitigation_actions
               SET status = 'cancelled', updated_at = UTC_TIMESTAMP()
               WHERE status = 'countdown'"""
        )
        if cursor.rowcount:
            logger.warning(reason)


def execute_due() -> None:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute(
            """SELECT m.id, m.device_id, d.name, d.code
               FROM mitigation_actions m
               JOIN devices d ON d.id = m.device_id
               WHERE m.status = 'countdown' AND m.due_at <= UTC_TIMESTAMP()"""
        )
        actions = cursor.fetchall()

        for action_id, device_id, name, code in actions:
            command_id = send_command(cursor, device_id, "off")
            cursor.execute(
                """UPDATE mitigation_actions
                   SET status = 'pending', device_command_id = %s, updated_at = UTC_TIMESTAMP()
                   WHERE id = %s AND status = 'countdown'""",
                (command_id, action_id),
            )
            alert(
                code,
                "MITIGASI",
                "warning",
                f"Perintah mematikan {name} dikirim; menunggu konfirmasi perangkat.",
            )


def restore_one() -> None:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute(
            """SELECT m.id, m.device_id, d.name, d.code
               FROM mitigation_actions m
               JOIN devices d ON d.id = m.device_id
               WHERE m.status = 'executed'
               ORDER BY m.id
               LIMIT 1"""
        )
        row = cursor.fetchone()
        if not row:
            return

        action_id, device_id, name, code = row
        command_id = send_command(cursor, device_id, "on")
        cursor.execute(
            """UPDATE mitigation_actions
               SET status = 'restoring', device_command_id = %s, updated_at = UTC_TIMESTAMP()
               WHERE id = %s AND status = 'executed'""",
            (command_id, action_id),
        )
    alert(
        code,
        "MITIGASI",
        "info",
        f"Perintah menyalakan kembali {name} dikirim; menunggu konfirmasi perangkat.",
    )


def has_executed() -> bool:
    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")
    with database.cursor() as cursor:
        cursor.execute("SELECT 1 FROM mitigation_actions WHERE status = 'executed' LIMIT 1")
        return cursor.fetchone() is not None


def step() -> None:
    global above_p3_since, above_p2_since, below_since, last_restore_at
    now = time.time()

    if database is None:
        raise RuntimeError("Mitigation database is not initialized.")

    if latched():
        cancel_countdowns("Proteksi terkunci: hitung mundur mitigasi dibatalkan.")
        above_p3_since = above_p2_since = below_since = None
        return

    power = total_power()
    if power is None:
        cancel_countdowns("Data meter hilang atau kedaluwarsa: mitigasi otomatis dihentikan.")
        above_p3_since = above_p2_since = below_since = None
        return

    contract = num("contract_power_w", 1000)
    percent = power / contract * 100 if contract > 0 else 0
    p3 = num("shed_p3_pct", 90)
    p2 = num("shed_p2_pct", 100)
    restore = num("restore_pct", 75)

    if percent >= p3:
        above_p3_since = above_p3_since or now
        start_countdown("shed_p3", 3)
    else:
        above_p3_since = None

    if percent >= p2:
        above_p2_since = above_p2_since or now
        if now - above_p2_since >= P2_SUSTAIN_S:
            start_countdown("shed_p2", 2)
    else:
        above_p2_since = None

    execute_due()

    if percent < restore and has_executed():
        below_since = below_since or now
        if now - below_since >= RESTORE_SUSTAIN_S and now - last_restore_at >= RESTORE_STEP_S:
            restore_one()
            last_restore_at = now
    else:
        below_since = None


def main() -> None:
    global database, worker_settings
    worker_settings = load_settings()
    configure_logging(worker_settings.log_level)
    database = connect_database(worker_settings)
    logger.info("Mitigation engine started.")

    try:
        while True:
            try:
                step()
            except pymysql.MySQLError:
                logger.exception("Mitigation engine could not access MySQL.")
            time.sleep(1)
    except KeyboardInterrupt:
        logger.info("Stopping mitigation engine.")
    finally:
        database.close()


if __name__ == "__main__":
    main()
