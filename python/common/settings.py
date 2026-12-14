import logging
import os
import re
from dataclasses import dataclass
from pathlib import Path
from typing import Mapping
from urllib.parse import unquote, urlparse


PROJECT_ROOT = Path(__file__).resolve().parents[2]
DEVICE_ID_PATTERN = re.compile(r"^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$")
LOG_LEVELS = {"DEBUG", "INFO", "WARNING", "ERROR", "CRITICAL"}


class WorkerConfigurationError(ValueError):
    pass


@dataclass(frozen=True)
class WorkerSettings:
    app_env: str
    db_host: str
    db_port: int
    db_name: str
    db_username: str
    db_password: str
    db_ssl_ca: str
    mqtt_host: str
    mqtt_port: int
    mqtt_username: str
    mqtt_password: str
    mqtt_tls: bool
    telemetry_topic_template: str
    command_topic_template: str
    acknowledgement_topic_template: str
    meter_device_id: str
    telemetry_max_clock_skew_seconds: int
    telemetry_stale_after_seconds: int
    command_ack_timeout_seconds: int
    log_level: str

    @classmethod
    def from_mapping(cls, values: Mapping[str, str]) -> "WorkerSettings":
        app_env = values.get("APP_ENV", "local").strip().lower()
        db_connection = values.get("DB_CONNECTION", "sqlite").strip().lower()
        if db_connection not in {"mysql", "mariadb"}:
            raise WorkerConfigurationError(
                "Python workers require DB_CONNECTION=mysql or mariadb; SQLite is not supported."
            )
        if values.get("DB_TIMEZONE", "+00:00").strip() != "+00:00":
            raise WorkerConfigurationError(
                "Python workers require DB_TIMEZONE=+00:00 for UTC timestamp consistency."
            )

        db_host, db_port, db_name, db_username, db_password = _database_values(values)
        if app_env not in {"local", "testing"}:
            if not db_password or db_username.lower() == "root":
                raise WorkerConfigurationError(
                    "Non-local workers require a non-root MySQL account and a database password."
                )

        mqtt_host = values.get("MQTT_HOST", "localhost").strip()
        if not mqtt_host:
            raise WorkerConfigurationError("MQTT_HOST must be set.")
        mqtt_port = _integer(values, "MQTT_PORT", 1883, minimum=1, maximum=65535)
        mqtt_username = values.get("MQTT_USERNAME", "")
        mqtt_password = values.get("MQTT_PASSWORD", "")
        if bool(mqtt_username) != bool(mqtt_password):
            raise WorkerConfigurationError(
                "MQTT_USERNAME and MQTT_PASSWORD must either both be set or both be empty."
            )

        mqtt_tls = _boolean(values, "MQTT_TLS", default=False)
        if app_env not in {"local", "testing"} and (not mqtt_username or not mqtt_tls):
            raise WorkerConfigurationError(
                "Non-local workers require MQTT credentials and MQTT_TLS=true."
            )

        meter_device_id = values.get("METER_DEVICE_ID", "meter01").strip()
        if not DEVICE_ID_PATTERN.fullmatch(meter_device_id):
            raise WorkerConfigurationError(
                "METER_DEVICE_ID must contain 1-50 letters, numbers, underscores, or hyphens."
            )

        telemetry_topic_template = _topic_template(
            values.get(
                "MQTT_TELEMETRY_TOPIC_TEMPLATE",
                "aula/pascasarjana/{device_id}/data",
            ),
            "device_id",
            "MQTT_TELEMETRY_TOPIC_TEMPLATE",
        )
        command_topic_template = _topic_template(
            values.get(
                "MQTT_COMMAND_TOPIC_TEMPLATE",
                "aula/pascasarjana/{device_code}/cmd",
            ),
            "device_code",
            "MQTT_COMMAND_TOPIC_TEMPLATE",
        )
        acknowledgement_topic_template = _topic_template(
            values.get(
                "MQTT_ACK_TOPIC_TEMPLATE",
                "aula/pascasarjana/{device_code}/ack",
            ),
            "device_code",
            "MQTT_ACK_TOPIC_TEMPLATE",
        )

        log_level = values.get("LOG_LEVEL", "INFO").strip().upper()
        if log_level not in LOG_LEVELS:
            raise WorkerConfigurationError(
                f"LOG_LEVEL must be one of: {', '.join(sorted(LOG_LEVELS))}."
            )

        return cls(
            app_env=app_env,
            db_host=db_host,
            db_port=db_port,
            db_name=db_name,
            db_username=db_username,
            db_password=db_password,
            db_ssl_ca=values.get("MYSQL_ATTR_SSL_CA", ""),
            mqtt_host=mqtt_host,
            mqtt_port=mqtt_port,
            mqtt_username=mqtt_username,
            mqtt_password=mqtt_password,
            mqtt_tls=mqtt_tls,
            telemetry_topic_template=telemetry_topic_template,
            command_topic_template=command_topic_template,
            acknowledgement_topic_template=acknowledgement_topic_template,
            meter_device_id=meter_device_id,
            telemetry_max_clock_skew_seconds=_integer(
                values,
                "TELEMETRY_MAX_CLOCK_SKEW_SECONDS",
                30,
                minimum=0,
                maximum=86400,
            ),
            telemetry_stale_after_seconds=_integer(
                values,
                "TELEMETRY_STALE_AFTER_SECONDS",
                10,
                minimum=1,
                maximum=3600,
            ),
            command_ack_timeout_seconds=_integer(
                values,
                "COMMAND_ACK_TIMEOUT_SECONDS",
                15,
                minimum=1,
                maximum=3600,
            ),
            log_level=log_level,
        )

    def database_connection_kwargs(self) -> dict[str, object]:
        kwargs: dict[str, object] = {
            "host": self.db_host,
            "port": self.db_port,
            "user": self.db_username,
            "password": self.db_password,
            "database": self.db_name,
            "charset": "utf8mb4",
            "autocommit": True,
            "connect_timeout": 5,
            "read_timeout": 30,
            "write_timeout": 30,
            "init_command": "SET time_zone = '+00:00'",
        }
        if self.db_ssl_ca:
            kwargs["ssl"] = {"ca": self.db_ssl_ca}
        return kwargs


def _database_values(values: Mapping[str, str]) -> tuple[str, int, str, str, str]:
    host = values.get("DB_HOST", "127.0.0.1")
    port_value = values.get("DB_PORT", "3306")
    database = values.get("DB_DATABASE", "")
    username = values.get("DB_USERNAME", "")
    password = values.get("DB_PASSWORD", "")

    database_url = values.get("DB_URL", "").strip()
    if database_url:
        try:
            parsed = urlparse(database_url)
            url_port = parsed.port
        except ValueError as error:
            raise WorkerConfigurationError("DB_URL contains an invalid host or port.") from error
        if parsed.scheme not in {"mysql", "mariadb", "mysql+pymysql"}:
            raise WorkerConfigurationError("DB_URL must use a MySQL or MariaDB URL.")
        if parsed.hostname:
            host = parsed.hostname
        if url_port is not None:
            port_value = str(url_port)
        if parsed.path and parsed.path != "/":
            database = unquote(parsed.path.lstrip("/"))
        if parsed.username is not None:
            username = unquote(parsed.username)
        if parsed.password is not None:
            password = unquote(parsed.password)

    host = host.strip()
    database = database.strip()
    username = username.strip()
    if not host or not database or not username:
        raise WorkerConfigurationError(
            "Set DB_HOST, DB_DATABASE, and DB_USERNAME, or provide them in DB_URL."
        )

    try:
        port = int(port_value)
    except (TypeError, ValueError) as error:
        raise WorkerConfigurationError("DB_PORT must be an integer.") from error
    if not 1 <= port <= 65535:
        raise WorkerConfigurationError("DB_PORT must be between 1 and 65535.")

    return host, port, database, username, password


def _integer(
    values: Mapping[str, str],
    name: str,
    default: int,
    *,
    minimum: int,
    maximum: int,
) -> int:
    try:
        value = int(values.get(name, str(default)))
    except (TypeError, ValueError) as error:
        raise WorkerConfigurationError(f"{name} must be an integer.") from error
    if not minimum <= value <= maximum:
        raise WorkerConfigurationError(
            f"{name} must be between {minimum} and {maximum}."
        )
    return value


def _boolean(values: Mapping[str, str], name: str, *, default: bool) -> bool:
    raw_value = values.get(name, str(default)).strip().lower()
    if raw_value in {"1", "true", "yes", "on"}:
        return True
    if raw_value in {"0", "false", "no", "off"}:
        return False
    raise WorkerConfigurationError(f"{name} must be true or false.")


def _topic_template(template: str, placeholder: str, name: str) -> str:
    marker = "{" + placeholder + "}"
    if (
        template.count(marker) != 1
        or marker not in template.split("/")
        or "+" in template
        or "#" in template
    ):
        raise WorkerConfigurationError(
            f"{name} must contain one {{{placeholder}}} topic segment and no MQTT wildcards."
        )
    try:
        rendered = template.format(**{placeholder: "device"})
    except (IndexError, KeyError, ValueError) as error:
        raise WorkerConfigurationError(f"{name} is not a valid topic template.") from error
    if not rendered or rendered.startswith("/") or rendered.endswith("/"):
        raise WorkerConfigurationError(f"{name} must be a non-empty MQTT topic.")
    return template


def load_settings() -> WorkerSettings:
    from dotenv import load_dotenv

    load_dotenv(PROJECT_ROOT / ".env", override=False)
    return WorkerSettings.from_mapping(os.environ)


def configure_logging(level: str) -> None:
    logging.basicConfig(
        level=getattr(logging, level),
        format="%(asctime)s %(levelname)s %(name)s: %(message)s",
    )
