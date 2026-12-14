import logging
import time
from datetime import datetime, timezone

import pymysql

from common.command_ack import (
    DeviceAcknowledgementValidationError,
    parse_device_acknowledgement,
    record_device_acknowledgement,
)
from common.database import connect_database, ensure_database_connection
from common.mqtt_client import connect_and_start, create_mqtt_client
from common.settings import configure_logging, load_settings
from common.telemetry import (
    TelemetryValidationError,
    parse_telemetry,
    topic_identifier,
    topic_matches_device,
)


logger = logging.getLogger(__name__)
settings = load_settings()
configure_logging(settings.log_level)
db = connect_database(settings)
last_alert_at: dict[tuple[str, str], float] = {}
out_of_range_since: dict[str, float] = {}
minute_buf: dict[tuple[str, datetime], dict[str, float]] = {}
meter_settings: dict[str, str] = {}
meter_settings_loaded_at = 0.0
alert_cooldown_seconds = 60
protection_delay_seconds = 5


def load_meter_settings() -> dict[str, str]:
    global meter_settings, meter_settings_loaded_at
    if meter_settings and time.time() - meter_settings_loaded_at < 30:
        return meter_settings

    ensure_database_connection(db)
    with db.cursor() as cursor:
        cursor.execute("SELECT `key`, `value` FROM settings")
        meter_settings = dict(cursor.fetchall())
    meter_settings_loaded_at = time.time()
    return meter_settings


def setting_number(key: str, default: float) -> float:
    return float(load_meter_settings().get(key, default))


def save_alert(device_code: str, category: str, level: str, message: str, *, force: bool = False) -> None:
    alert_key = (device_code, category)
    current_time = time.time()
    if not force and current_time - last_alert_at.get(alert_key, 0) < alert_cooldown_seconds:
        return
    last_alert_at[alert_key] = current_time

    ensure_database_connection(db)
    with db.cursor() as cursor:
        cursor.execute(
            """INSERT INTO alerts
                   (device_code, category, level, message, created_at, updated_at)
               VALUES (%s, %s, %s, %s, UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
            (device_code, category, level, message),
        )
    logger.info("Alert %s for %s: %s", category, device_code, message)


def latch_protection(device_code: str, reason: str) -> None:
    """Lock the system and queue off commands without claiming relays changed."""
    ensure_database_connection(db)
    with db.cursor() as cursor:
        cursor.execute("SELECT `value` FROM settings WHERE `key` = 'protection_state'")
        row = cursor.fetchone()
        if row and row[0] == "latched":
            return

        cursor.execute(
            """INSERT INTO settings (`key`, `value`, created_at, updated_at)
               VALUES ('protection_state', 'latched', UTC_TIMESTAMP(), UTC_TIMESTAMP())
               ON DUPLICATE KEY UPDATE `value` = 'latched', updated_at = UTC_TIMESTAMP()"""
        )
        cursor.execute(
            """INSERT INTO protection_events (event_type, message, created_at, updated_at)
               VALUES ('TRIP', %s, UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
            (reason,),
        )
        cursor.execute("SELECT id, code FROM devices WHERE priority >= 2 AND is_on = 1")
        devices = cursor.fetchall()

        for device_id, _device_code in devices:
            cursor.execute(
                """SELECT id FROM device_commands
                   WHERE device_id = %s AND action = 'off'
                     AND status IN ('pending', 'sent', 'timed_out')
                   ORDER BY id DESC LIMIT 1""",
                (device_id,),
            )
            if cursor.fetchone():
                continue

            cursor.execute(
                """INSERT INTO device_commands
                       (device_id, action, status, created_at, updated_at)
                   VALUES (%s, 'off', 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
                (device_id,),
            )

    save_alert(
        device_code,
        "PROTEKSI",
        "danger",
        reason + ". Perintah pemutusan P2/P3 dikirim; tunggu konfirmasi perangkat.",
        force=True,
    )


def check_voltage_rules(telemetry: dict[str, object]) -> None:
    over = setting_number("overvoltage_v", 235)
    under = setting_number("undervoltage_v", 190)
    voltage = float(telemetry["voltage"])
    device_code = str(telemetry["device_id"])
    current_time = time.time()

    if voltage > over or voltage < under:
        save_alert(
            device_code,
            "TEGANGAN",
            "danger",
            f"Tegangan {voltage:.1f} V di luar batas {under:.0f}-{over:.0f} V",
        )
        since = out_of_range_since.setdefault(device_code, current_time)
        if current_time - since >= protection_delay_seconds:
            latch_protection(
                device_code,
                f"Tegangan {voltage:.1f} V di luar batas selama {protection_delay_seconds} detik",
            )
    else:
        out_of_range_since.pop(device_code, None)


def aggregate(telemetry: dict[str, object], timestamp: datetime) -> None:
    minute = timestamp.replace(second=0, microsecond=0)
    key = (str(telemetry["device_id"]), minute)
    bucket = minute_buf.setdefault(
        key,
        {"count": 0.0, "power_sum": 0.0, "power_max": 0.0, "voltage_sum": 0.0, "energy_last": 0.0},
    )
    power = float(telemetry["power"])
    bucket["count"] += 1
    bucket["power_sum"] += power
    bucket["power_max"] = max(bucket["power_max"], power)
    bucket["voltage_sum"] += float(telemetry["voltage"])
    bucket["energy_last"] = float(telemetry["energy_kwh"])

    for old_key in [key for key in minute_buf if key[1] < minute]:
        flush(old_key, minute_buf.pop(old_key))


def flush(key: tuple[str, datetime], bucket: dict[str, float]) -> None:
    device_code, minute = key
    ensure_database_connection(db)
    with db.cursor() as cursor:
        cursor.execute(
            """INSERT INTO minute_readings
                   (device_code, minute_at, avg_power, max_power, avg_voltage, energy_kwh)
               VALUES (%s, %s, %s, %s, %s, %s)
               ON DUPLICATE KEY UPDATE
                   avg_power = VALUES(avg_power), max_power = VALUES(max_power),
                   avg_voltage = VALUES(avg_voltage), energy_kwh = VALUES(energy_kwh)""",
            (
                device_code,
                minute.strftime("%Y-%m-%d %H:%M:%S"),
                bucket["power_sum"] / bucket["count"],
                bucket["power_max"],
                bucket["voltage_sum"] / bucket["count"],
                bucket["energy_last"],
            ),
        )


def on_connect(client, userdata, flags, reason_code, properties) -> None:
    if reason_code.is_failure:
        logger.error("MQTT connection failed: %s", reason_code)
        return

    telemetry_topic = settings.telemetry_topic_template.format(device_id="+")
    acknowledgement_topic = settings.acknowledgement_topic_template.format(device_code="+")
    client.subscribe([(telemetry_topic, 1), (acknowledgement_topic, 1)])
    logger.info("Subscribed to telemetry and device acknowledgements.")


def handle_acknowledgement(topic: str, payload: bytes) -> None:
    device_code = topic_identifier(
        topic,
        settings.acknowledgement_topic_template,
        "device_code",
    )
    if device_code is None:
        logger.warning("Ignoring acknowledgement from an invalid MQTT topic.")
        return

    acknowledgement = parse_device_acknowledgement(
        payload,
        now=datetime.now(timezone.utc),
        max_clock_skew_seconds=settings.telemetry_max_clock_skew_seconds,
    )
    outcome = record_device_acknowledgement(db, device_code, acknowledgement)
    logger.info(
        "Device acknowledgement %s for command %s from %s.",
        outcome,
        acknowledgement.command_id,
        device_code,
    )


def handle_telemetry(topic: str, payload: bytes) -> None:
    telemetry = parse_telemetry(
        payload,
        now=datetime.now(timezone.utc),
        max_clock_skew_seconds=settings.telemetry_max_clock_skew_seconds,
    )
    if not topic_matches_device(
        topic,
        telemetry["device_id"],
        settings.telemetry_topic_template,
    ):
        logger.warning("Ignoring telemetry whose topic and device identifier do not match.")
        return

    timestamp = telemetry["timestamp"]
    ensure_database_connection(db)
    with db.cursor() as cursor:
        cursor.execute(
            """INSERT INTO energy_readings
                   (device_id, voltage, `current`, power, energy_kwh, recorded_at, created_at, updated_at)
               VALUES (%s, %s, %s, %s, %s, %s, UTC_TIMESTAMP(), UTC_TIMESTAMP())""",
            (
                telemetry["device_id"],
                telemetry["voltage"],
                telemetry["current"],
                telemetry["power"],
                telemetry["energy_kwh"],
                timestamp.strftime("%Y-%m-%d %H:%M:%S"),
            ),
        )

    check_voltage_rules(telemetry)
    aggregate(telemetry, timestamp)


def on_message(client, userdata, message) -> None:
    try:
        if topic_identifier(
            message.topic,
            settings.acknowledgement_topic_template,
            "device_code",
        ) is not None:
            handle_acknowledgement(message.topic, message.payload)
        else:
            handle_telemetry(message.topic, message.payload)
    except (DeviceAcknowledgementValidationError, TelemetryValidationError) as error:
        logger.warning("Rejected MQTT message on %s: %s", message.topic, error)
    except pymysql.MySQLError:
        logger.exception("Could not process MQTT message on %s.", message.topic)


def main() -> None:
    client = create_mqtt_client(settings, "smart-meter-subscriber")
    client.on_connect = on_connect
    client.on_message = on_message
    connect_and_start(client, settings)
    try:
        while True:
            time.sleep(1)
    except KeyboardInterrupt:
        logger.info("Stopping subscriber.")
    finally:
        client.loop_stop()
        client.disconnect()
        db.close()


if __name__ == "__main__":
    main()
