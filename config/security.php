<?php

return [
    'registration_enabled' => env('REGISTRATION_ENABLED', env('APP_ENV', 'production') !== 'production'),
    'demo_admin_password' => env('DEMO_ADMIN_PASSWORD', 'admin123'),
    'demo_collector_password' => env('DEMO_COLLECTOR_PASSWORD', 'collector123'),
];
