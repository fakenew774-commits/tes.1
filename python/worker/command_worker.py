import json
import logging
import time
from datetime import datetime, timedelta, timezone

import pymysql

from common.database import connect_database, ensure_database_connection
from common.mqtt_client import connect_and_start, create_mqtt_client
from common.settings import configure_logging, load_settings


logger = logging.getLogger(__name__)
settings = load_settings()
configure_logging(settings.log_level)
db = connect_database(settings)
client = create_mqtt_client(settings, "smart-meter-command-worker")

PENDING_SQL = """
    SELECT c.id, d.code, c.action
    FROM device_commands c
    JOIN devices d ON d.id = c.device_id
    WHERE c.status = 'pending'
    ORDER BY c.id
    LIMIT 20
"""


def mark_timed_out() -> None:
    cutoff = datetime.now(timezone.utc) - timedelta(
        seconds=settings.command_ack_timeout_seconds
    )
    with db.cursor() as cursor:
        cursor.execute(
            """UPDATE device_commands
               SET status = 'timed_out',
                   failure_reason = 'Kondisi fisik belum diketahui; periksa perangkat.',
                   updated_at = UTC_TIMESTAMP()
               WHERE status = 'sent' AND sent_at <= %s""",
            (cutoff.strftime("%Y-%m-%d %H:%M:%S"),),
        )
        if cursor.rowcount:
            logger.warning("%s command(s) timed out while waiting for device acknowledgement.", cursor.rowcount)


def publish_pending() -> None:
    if not client.is_connected():
        return

    with db.cursor() as cursor:
        cursor.execute(PENDING_SQL)
        commands = cursor.fetchall()

    for command_id, device_code, action in commands:
        topic = settings.command_topic_template.format(device_code=device_code)
        payload = json.dumps({"command_id": command_id, "action": action})
        result = client.publish(topic, payload, qos=1)
        if result.rc != 0:
            logger.warning("Could not publish command %s to %s.", command_id, topic)
            continue

        try:
            result.wait_for_publish(timeout=5)
        except RuntimeError:
            logger.warning("MQTT connection closed before command %s was delivered.", command_id)
            continue
        if not result.is_published():
            logger.warning("Broker did not acknowledge command %s.", command_id)
            continue

        with db.cursor() as cursor:
            cursor.execute(
                """UPDATE device_commands
                   SET status = 'sent', sent_at = UTC_TIMESTAMP(),
                       failure_reason = NULL, updated_at = UTC_TIMESTAMP()
                   WHERE id = %s AND status = 'pending'""",
                (command_id,),
            )
        logger.info("Published command %s to %s.", command_id, topic)


def main() -> None:
    connect_and_start(client, settings)
    logger.info("Command worker started.")
    try:
        while True:
            try:
                ensure_database_connection(db)
                mark_timed_out()
                publish_pending()
            except pymysql.MySQLError:
                logger.exception("Command worker could not access MySQL.")
            time.sleep(1)
    except KeyboardInterrupt:
        logger.info("Stopping command worker.")
    finally:
        client.loop_stop()
        client.disconnect()
        db.close()


if __name__ == "__main__":
    main()
