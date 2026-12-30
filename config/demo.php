<?php

return [
    // Demo pubblica: solo lettura, tranne le poche azioni in DemoMode.
    'enabled' => (bool) env('DEMO_MODE', false),
    'email' => env('DEMO_EMAIL', 'demo@example.com'),
    'password' => env('DEMO_PASSWORD', 'demo-zeniith'),
];
