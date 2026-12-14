import json
import unittest
from datetime import datetime, timezone

from common.command_ack import (
    DeviceAcknowledgement,
    DeviceAcknowledgementValidationError,
    parse_device_acknowledgement,
    record_device_acknowledgement,
)
from common.telemetry import topic_identifier


def valid_acknowledgement() -> dict[str, object]:
    return {
        "command_id": 42,
        "action": "off",
        "status": "applied",
        "timestamp": "2026-03-02T12:00:00Z",
    }


class FakeCursor:
    def __init__(self, connection) -> None:
        self.connection = connection
        self.rowcount = 1
        self.result = None

    def __enter__(self):
        return self

    def __exit__(self, *_args) -> None:
        return None

    def execute(self, query: str, params: tuple = ()) -> None:
        self.connection.statements.append((query, params))
        if query.lstrip().startswith("SELECT c.device_id"):
            self.result = self.connection.command_row

    def fetchone(self):
        return self.result


class FakeConnection:
    def __init__(self, command_row) -> None:
        self.command_row = command_row
        self.statements: list[tuple[str, tuple]] = []
        self.committed = False
        self.rolled_back = False

    def begin(self) -> None:
        return None

    def cursor(self) -> FakeCursor:
        return FakeCursor(self)

    def commit(self) -> None:
        self.committed = True

    def rollback(self) -> None:
        self.rolled_back = True


class DeviceAcknowledgementTests(unittest.TestCase):
    def test_parser_accepts_applied_ack_and_normalizes_timestamp(self) -> None:
        now = datetime(2026, 3, 2, 12, 0, 30, tzinfo=timezone.utc)

        acknowledgement = parse_device_acknowledgement(
            json.dumps(valid_acknowledgement()),
            now=now,
        )

        self.assertEqual(acknowledgement.command_id, 42)
        self.assertEqual(acknowledgement.timestamp, now.replace(second=0))
        self.assertEqual(acknowledgement.status, "applied")

    def test_parser_rejects_boolean_command_id_and_invalid_action(self) -> None:
        payload = valid_acknowledgement()
        payload["command_id"] = True
        with self.assertRaisesRegex(DeviceAcknowledgementValidationError, "positive integer"):
            parse_device_acknowledgement(json.dumps(payload))

        payload = valid_acknowledgement()
        payload["action"] = ["off"]
        with self.assertRaisesRegex(DeviceAcknowledgementValidationError, "action must be"):
            parse_device_acknowledgement(json.dumps(payload))

    def test_ack_topic_extracts_one_device_code_segment(self) -> None:
        template = "aula/pascasarjana/{device_code}/ack"

        self.assertEqual(
            topic_identifier("aula/pascasarjana/lampu-aula/ack", template, "device_code"),
            "lampu-aula",
        )
        self.assertIsNone(
            topic_identifier(
                "aula/pascasarjana/lampu/aula/ack",
                template,
                "device_code",
            )
        )

    def test_applied_ack_changes_device_state_and_closes_mitigation(self) -> None:
        connection = FakeConnection((7, "lampu-aula", "off", "sent"))
        acknowledgement = DeviceAcknowledgement(
            command_id=42,
            action="off",
            status="applied",
            timestamp=datetime(2026, 3, 2, 12, 0, tzinfo=timezone.utc),
            message=None,
        )

        outcome = record_device_acknowledgement(
            connection,
            "lampu-aula",
            acknowledgement,
        )

        state_update = next(
            statement
            for statement in connection.statements
            if statement[0].startswith("UPDATE devices SET is_on")
        )
        self.assertEqual(outcome, "confirmed")
        self.assertEqual(state_update[1], (0, 7))
        self.assertIn("state_confirmed_at = NOW()", state_update[0])
        self.assertTrue(connection.committed)

    def test_rejected_ack_does_not_change_device_state(self) -> None:
        connection = FakeConnection((7, "lampu-aula", "off", "sent"))
        acknowledgement = DeviceAcknowledgement(
            command_id=42,
            action="off",
            status="rejected",
            timestamp=datetime(2026, 3, 2, 12, 0, tzinfo=timezone.utc),
            message="relay fault",
        )

        outcome = record_device_acknowledgement(
            connection,
            "lampu-aula",
            acknowledgement,
        )

        self.assertEqual(outcome, "failed")
        self.assertFalse(
            any(query.startswith("UPDATE devices SET is_on") for query, _ in connection.statements)
        )
        self.assertTrue(
            any("SET status = 'failed'" in query for query, _ in connection.statements)
        )

    def test_late_ack_resolves_timed_out_command(self) -> None:
        connection = FakeConnection((7, "lampu-aula", "off", "timed_out"))
        acknowledgement = DeviceAcknowledgement(
            command_id=42,
            action="off",
            status="applied",
            timestamp=datetime(2026, 3, 2, 12, 0, tzinfo=timezone.utc),
            message=None,
        )

        outcome = record_device_acknowledgement(
            connection,
            "lampu-aula",
            acknowledgement,
        )

        self.assertEqual(outcome, "confirmed")
        self.assertTrue(connection.committed)

    def test_ack_from_wrong_device_is_ignored(self) -> None:
        connection = FakeConnection((7, "lampu-aula", "off", "sent"))
        acknowledgement = DeviceAcknowledgement(
            command_id=42,
            action="off",
            status="applied",
            timestamp=datetime(2026, 3, 2, 12, 0, tzinfo=timezone.utc),
            message=None,
        )

        outcome = record_device_acknowledgement(
            connection,
            "lampu-lain",
            acknowledgement,
        )

        self.assertEqual(outcome, "mismatch")
        self.assertTrue(connection.rolled_back)
        self.assertFalse(
            any(query.startswith("UPDATE devices SET is_on") for query, _ in connection.statements)
        )


if __name__ == "__main__":
    unittest.main()
