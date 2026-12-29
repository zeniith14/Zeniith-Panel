<?php

return [
    // Disco dei file caricati a mano: "local" (privato) oppure "s3".
    // Per s3 serve anche il pacchetto league/flysystem-aws-s3-v3.
    'disk' => env('DOCUMENTS_DISK', 'local'),

    // Dimensione massima di un file, in kilobyte.
    'max_kb' => (int) env('DOCUMENTS_MAX_KB', 20480),

    // Estensioni accettate; il contenuto deve corrispondere.
    'extensions' => ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'svg', 'xml', 'drawio', 'txt', 'csv', 'zip', 'docx', 'xlsx', 'odt', 'ods'],
];
