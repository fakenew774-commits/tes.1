import json
import unittest
from datetime import datetime, timezone

from common.settings import WorkerConfigurationError, WorkerSettings
from common.telemetry import (
    TelemetryValidationError,
    parse_telemetry,
    topic_matches_device,
)


def local_environment() -> dict[str, str]:
    return {
        "APP_ENV": "local",
        "DB_CONNECTION": "mysql",
        "DB_HOST": "127.0.0.1",
        "DB_PORT": "3306",
        "DB_DATABASE": "smart_meter",
        "DB_USERNAME": "meter_user",
        "DB_PASSWORD": "",
        "MQTT_HOST": "localhost",
        "MQTT_PORT": "1883",
        "MQTT_TLS": "false",
    }


def valid_payload() -> dict[str, object]:
    return {
        "device_id": "meter01",
        "voltage": 220,
        "current": 1.25,
        "power": 275,
        "energy_kwh": 152.001,
        "timestamp": "2026-03-02T12:00:00Z",
    }


class WorkerSettingsTests(unittest.TestCase):
    def test_worker_rejects_sqlite_database_configuration(self) -> None:
        environment = local_environment()
        environment["DB_CONNECTION"] = "sqlite"

        with self.assertRaisesRegex(WorkerConfigurationError, "SQLite is not supported"):
            WorkerSettings.from_mapping(environment)

    def test_worker_rejects_non_utc_database_timezone(self) -> None:
        environment = local_environment()
        environment["DB_TIMEZONE"] = "+07:00"

        with self.assertRaisesRegex(WorkerConfigurationError, "DB_TIMEZONE=\\+00:00"):
            WorkerSettings.from_mapping(environment)

    def test_mysql_url_uses_url_credentials_and_enforces_utc_session(self) -> None:
        environment = local_environment()
        environment["DB_URL"] = "mysql://meter%40user:p%40ss@db.example:3307/smart_meter"
        settings = WorkerSettings.from_mapping(environment)

        self.assertEqual(settings.db_username, "meter@user")
        self.assertEqual(settings.db_password, "p@ss")
        self.assertEqual(settings.database_connection_kwargs()["init_command"], "SET time_zone = '+00:00'")

    def test_non_local_worker_requires_database_and_broker_security(self) -> None:
        environment = local_environment()
        environment["APP_ENV"] = "production"
        environment["DB_USERNAME"] = "meter_worker"
        environment["DB_PASSWORD"] = "secure-db-password"
        environment["MQTT_USERNAME"] = "meter_worker"
        environment["MQTT_PASSWORD"] = "secure-mqtt-password"
        environment["MQTT_TLS"] = "true"

        settings = WorkerSettings.from_mapping(environment)

        self.assertTrue(settings.mqtt_tls)

    def test_non_local_worker_rejects_missing_tls(self) -> None:
        environment = local_environment()
        environment["APP_ENV"] = "production"
        environment["DB_USERNAME"] = "meter_worker"
        environment["DB_PASSWORD"] = "secure-db-password"
        environment["MQTT_USERNAME"] = "meter_worker"
        environment["MQTT_PASSWORD"] = "secure-mqtt-password"

        with self.assertRaisesRegex(WorkerConfigurationError, "MQTT_TLS=true"):
            WorkerSettings.from_mapping(environment)

    def test_mqtt_username_requires_password(self) -> None:
        environment = local_environment()
        environment["MQTT_USERNAME"] = "meter_user"

        with self.assertRaisesRegex(WorkerConfigurationError, "must either both be set"):
            WorkerSettings.from_mapping(environment)

    def test_worker_settings_define_ack_topic_and_timeout(self) -> None:
        settings = WorkerSettings.from_mapping(local_environment())

        self.assertEqual(
            settings.acknowledgement_topic_template,
            "aula/pascasarjana/{device_code}/ack",
        )
        self.assertEqual(settings.command_ack_timeout_seconds, 15)


class TelemetryContractTests(unittest.TestCase):
    def test_valid_timestamp_is_normalized_to_utc(self) -> None:
        payload = valid_payload()
        payload["timestamp"] = "2026-03-02T19:00:00+07:00"

        telemetry = parse_telemetry(
            json.dumps(payload),
            now=datetime(2026, 3, 2, 12, 0, 30, tzinfo=timezone.utc),
        )

        self.assertEqual(
            telemetry["timestamp"],
            datetime(2026, 3, 2, 12, 0, tzinfo=timezone.utc),
        )

    def test_timestamp_without_timezone_is_rejected(self) -> None:
        payload = valid_payload()
        payload["timestamp"] = "2026-03-02T12:00:00"

        with self.assertRaisesRegex(TelemetryValidationError, "timezone"):
            parse_telemetry(json.dumps(payload))

    def test_non_finite_measurement_is_rejected(self) -> None:
        payload = valid_payload()
        payload["power"] = float("nan")

        with self.assertRaisesRegex(TelemetryValidationError, "power is outside"):
            parse_telemetry(json.dumps(payload))

    def test_timestamp_too_far_in_future_is_rejected(self) -> None:
        payload = valid_payload()
        payload["timestamp"] = "2026-03-02T12:01:00Z"

        with self.assertRaisesRegex(TelemetryValidationError, "too far in the future"):
            parse_telemetry(
                json.dumps(payload),
                now=datetime(2026, 3, 2, 12, 0, 0, tzinfo=timezone.utc),
            )

    def test_topic_device_must_match_payload_device(self) -> None:
        topic_template = "aula/pascasarjana/{device_id}/data"

        self.assertTrue(
            topic_matches_device(
                "aula/pascasarjana/meter01/data",
                "meter01",
                topic_template,
            )
        )
        self.assertFalse(
            topic_matches_device(
                "aula/pascasarjana/meter02/data",
                "meter01",
                topic_template,
            )
        )


if __name__ == "__main__":
    unittest.main()
