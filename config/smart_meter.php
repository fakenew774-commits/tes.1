<?php

return [
    'telemetry_stale_after_seconds' => (int) env('TELEMETRY_STALE_AFTER_SECONDS', 10),
    'raw_retention_days' => (int) env('ENERGY_READINGS_RETENTION_DAYS', 30),
    'minute_retention_days' => (int) env('MINUTE_READINGS_RETENTION_DAYS', 730),
];
