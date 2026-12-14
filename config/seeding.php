<?php

return [
    'local_accounts' => [
        [
            'email' => env('LOCAL_OPERATOR_EMAIL', 'operator@example.test'),
            'name' => 'Operator',
            'password' => env('LOCAL_OPERATOR_PASSWORD'),
            'role' => 'operator',
        ],
        [
            'email' => env('LOCAL_SUPERVISOR_EMAIL', 'supervisor@example.test'),
            'name' => 'Supervisor',
            'password' => env('LOCAL_SUPERVISOR_PASSWORD'),
            'role' => 'supervisor',
        ],
        [
            'email' => env('LOCAL_TECHNICIAN_EMAIL', 'technician@example.test'),
            'name' => 'Teknisi',
            'password' => env('LOCAL_TECHNICIAN_PASSWORD'),
            'role' => 'teknisi',
        ],
    ],
];
