<?php

return [
    // Explicit activation instant is mandatory; never replay historical events.
    'enabled' => env('ABM_SECURITY_ALERTS_ENABLED', false),
    'enabled_from' => env('ABM_SECURITY_ALERTS_ENABLED_FROM'),
    'smtp_host' => env('ABM_SECURITY_ALERTS_SMTP_HOST'),
    'smtp_port' => env('ABM_SECURITY_ALERTS_SMTP_PORT', 465),
    'smtp_username' => env('ABM_SECURITY_ALERTS_SMTP_USERNAME'),
    'smtp_password' => env('ABM_SECURITY_ALERTS_SMTP_PASSWORD'),
    'from_address' => env('ABM_SECURITY_ALERTS_FROM'),
];
