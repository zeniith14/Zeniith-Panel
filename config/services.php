<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Token bearer statico per gli endpoint /api/audit/*, consumato dal bot
    // Python "audit-centralizzato" (Zabbix + OSINT). Segreto indipendente
    // da DANEA_SYNC_TOKEN: i due script non condividono credenziali.
    'audit_ingest' => [
        'token' => env('AUDIT_INGEST_TOKEN'),
    ],

    // Assistente vocale AI (GUI-CHIAMATE): token bearer statico per gli
    // endpoint /api/voice/*, più tipologia e assegnatario dei ticket che apre.
    // La tipologia deve esistere tra quelle configurate nell'assistenza.
    'voice_ai' => [
        'token' => env('VOICE_AI_TOKEN'),
        'ticket_type' => env('VOICE_AI_TICKET_TYPE', 'Guasto'),
        'ticket_assignee' => env('VOICE_AI_TICKET_ASSIGNEE'),
    ],

    'relay' => [
        'url' => env('RELAY_URL'),
        'control_token' => env('RELAY_CONTROL_TOKEN'),
        'public_key_path' => env('RELAY_PUBLIC_KEY_PATH'),
        'private_key_path' => env('RELAY_PRIVATE_KEY_PATH'),
        'private_key_passphrase' => env('RELAY_PRIVATE_KEY_PASSPHRASE'),
    ],

    // Preview locale del Business Insight V2 con dati fittizi (richiesto
    // esplicitamente, 14/09/2026: lavorare sul layout senza deploy e
    // senza dati cliente veri) - la route è comunque disponibile in
    // ambiente 'local' di suo; questo flag serve solo per abilitarla
    // ESPLICITAMENTE anche fuori da 'local' (es. un ambiente di staging),
    // mai per abilitarla in produzione di default.
    'business_insight_preview' => env('BUSINESS_INSIGHT_PREVIEW', false),

];
