import unittest
import sqlite3
from datetime import datetime, timedelta, timezone

from worker.mitigation_engine import LATEST_DEVICE_READINGS_SQL, sum_fresh_power


class MitigationFreshnessTests(unittest.TestCase):
    def setUp(self) -> None:
        self.now = datetime(2026, 12, 3, 12, 0, tzinfo=timezone.utc)

    def test_sums_power_only_when_all_latest_readings_are_fresh(self) -> None:
        readings = [
            (250.0, self.now - timedelta(seconds=3)),
            (100.0, self.now - timedelta(seconds=10)),
        ]

        self.assertEqual(sum_fresh_power(readings, self.now, 10), 350.0)

    def test_stale_latest_reading_disables_mitigation_input(self) -> None:
        readings = [
            (250.0, self.now - timedelta(seconds=3)),
            (100.0, self.now - timedelta(seconds=11)),
        ]

        self.assertIsNone(sum_fresh_power(readings, self.now, 10))

    def test_missing_readings_disable_mitigation_input(self) -> None:
        self.assertIsNone(sum_fresh_power([], self.now, 10))

    def test_device_without_a_reading_disables_mitigation_input(self) -> None:
        readings = [
            (250.0, self.now - timedelta(seconds=3)),
            (None, None),
        ]

        self.assertIsNone(sum_fresh_power(readings, self.now, 10))

    def test_latest_readings_query_includes_devices_without_telemetry(self) -> None:
        connection = sqlite3.connect(":memory:")
        connection.executescript(
            """CREATE TABLE devices (code TEXT);
               CREATE TABLE energy_readings (
                   id INTEGER PRIMARY KEY,
                   device_id TEXT,
                   power REAL,
                   recorded_at TEXT
               );
               INSERT INTO devices (code) VALUES ('meter-a'), ('meter-b');
               INSERT INTO energy_readings (device_id, power, recorded_at)
               VALUES ('meter-a', 250, '2026-12-03T11:59:57+00:00');"""
        )

        rows = connection.execute(LATEST_DEVICE_READINGS_SQL).fetchall()
        readings = [
            (
                power,
                datetime.fromisoformat(recorded_at) if recorded_at is not None else None,
            )
            for power, recorded_at in rows
        ]

        self.assertIn((None, None), readings)
        self.assertIsNone(sum_fresh_power(readings, self.now, 10))

    def test_far_future_reading_disables_mitigation_input(self) -> None:
        readings = [(250.0, self.now + timedelta(seconds=31))]

        self.assertIsNone(sum_fresh_power(readings, self.now, 10))


if __name__ == "__main__":
    unittest.main()
