import paho.mqtt.client as mqtt

from common.settings import WorkerSettings


def create_mqtt_client(
    settings: WorkerSettings,
    client_id: str,
    *,
    persistent_session: bool = False,
    manual_ack: bool = False,
) -> mqtt.Client:
    client = mqtt.Client(
        mqtt.CallbackAPIVersion.VERSION2,
        client_id=client_id,
        clean_session=not persistent_session,
        manual_ack=manual_ack,
    )
    if settings.mqtt_username:
        client.username_pw_set(settings.mqtt_username, settings.mqtt_password)
    if settings.mqtt_tls:
        client.tls_set()
    client.reconnect_delay_set(min_delay=1, max_delay=30)
    return client


def connect_and_start(client: mqtt.Client, settings: WorkerSettings) -> None:
    client.connect_async(settings.mqtt_host, settings.mqtt_port, keepalive=60)
    client.loop_start()
