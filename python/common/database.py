import logging
import time

import pymysql

from common.settings import WorkerSettings


logger = logging.getLogger(__name__)


def connect_database(settings: WorkerSettings) -> pymysql.Connection:
    delay_seconds = 1
    while True:
        try:
            return pymysql.connect(**settings.database_connection_kwargs())
        except pymysql.MySQLError:
            logger.exception(
                "MySQL connection failed; retrying in %s seconds.",
                delay_seconds,
            )
            time.sleep(delay_seconds)
            delay_seconds = min(delay_seconds * 2, 30)


def ensure_database_connection(connection: pymysql.Connection) -> None:
    connection.ping(reconnect=True)
