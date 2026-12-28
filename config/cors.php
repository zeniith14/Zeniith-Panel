<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    // Origini delle WebView Capacitor per lo sviluppo locale su LAN.
    'allowed_origins' => ['http://localhost', 'https://localhost', 'capacitor://localhost'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
