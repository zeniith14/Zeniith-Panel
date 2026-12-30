<?php

return [
    // Demo pubblica: solo lettura, tranne le poche azioni in DemoMode.
    'enabled' => (bool) env('DEMO_MODE', false),
    'email' => env('DEMO_EMAIL', 'demo@example.com'),
    'password' => env('DEMO_PASSWORD', 'demo-zeniith'),
    // App accese sulla demo, separate da virgola (es. "panel/billing,panel/sales"):
    // poche, perché il menu si capisca al primo sguardo. Vuoto = come sono.
    'apps' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEMO_APPS', 'panel/billing,panel/analytics,panel/crm-pipeline,panel/helpdesk,panel/sales,panel/subscriptions,'
        .'panel/warehouse,panel/purchasing,panel/projects,panel/communications,panel/appointments,panel/calendar'))))),
];
