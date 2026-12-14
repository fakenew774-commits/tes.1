import json
import random
import time
from datetime import datetime

import paho.mqtt.client as mqtt

BROKER = "localhost"
PORT = 1883
TOPIC = "aula/pascasarjana/meter01/data"

client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION2)
client.connect(BROKER, PORT)
client.loop_start()

energy_kwh = 152.0

while True:
    voltage = round(random.uniform(218, 222), 2)

    # Sesekali simulasikan beban puncak (sekitar 1000 W) untuk menguji mitigasi
    if random.random() < 0.08:
        current = round(random.uniform(4.2, 5.2), 3)
    else:
        current = round(random.uniform(0.8, 2.5), 3)

    power = round(voltage * current, 2)
    energy_kwh += (power / 1000) * (2 / 3600)

    payload = {
        "device_id": "meter01",
        "voltage": voltage,
        "current": current,
        "power": power,
        "energy_kwh": round(energy_kwh, 3),
        "timestamp": datetime.now().isoformat(timespec="seconds"),
    }
    client.publish(TOPIC, json.dumps(payload), qos=1)
    print("Terkirim:", payload)
    time.sleep(2)
