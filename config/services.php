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

    // Integrazione col ticketing Zammad già in uso (non ne creiamo uno
    // nuovo): ogni Cliente diventa un'Organizzazione su Zammad. Token da
    // Admin -> Il mio profilo -> Token API su un utente con permessi
    // sulle Organizzazioni.
    'zammad' => [
        'url' => env('ZAMMAD_URL'),
        'token' => env('ZAMMAD_API_TOKEN'),
        'verify_ssl' => env('ZAMMAD_VERIFY_SSL', true),
        'ca_path' => env('ZAMMAD_CA_PATH'),
        'webhook_token' => env('ZAMMAD_WEBHOOK_TOKEN'),
        // Gruppo su cui aprire il ticket di un ordine di lavoro creato a mano.
        'work_order_group' => env('ZAMMAD_WORK_ORDER_GROUP', 'Operatori::Supporto Tecnico'),
    ],

    // Assistente vocale AI (GUI-CHIAMATE): token bearer statico per gli
    // endpoint /api/voice/*, più i valori fissi con cui apre i ticket
    // Zammad. I nomi interni dei campi personalizzati (tipo ticket, modalità
    // intervento) e l'utente proprietario si possono forzare da env; se
    // vuoti vengono cercati via API Zammad per etichetta/nome.
    'voice_ai' => [
        'token' => env('VOICE_AI_TOKEN'),
        'zammad_group' => env('VOICE_AI_ZAMMAD_GROUP', 'Operatori'),
        'zammad_owner_name' => env('VOICE_AI_ZAMMAD_OWNER', 'Operatore'),
        'zammad_owner_id' => env('VOICE_AI_ZAMMAD_OWNER_ID'),
        'zammad_priority' => env('VOICE_AI_ZAMMAD_PRIORITY', '2 normal'),
        'zammad_type_field' => env('VOICE_AI_ZAMMAD_TYPE_FIELD'),
        'ticket_type' => env('VOICE_AI_TICKET_TYPE', 'Internet'),
        'zammad_mode_field' => env('VOICE_AI_ZAMMAD_MODE_FIELD'),
        'intervention_mode' => env('VOICE_AI_INTERVENTION_MODE', 'Remoto'),
        // Stato del ticket del segretario vocale in base alla modalità scelta
        // a voce: da remoto resta aperto, in sede passa in lavorazione.
        'state_remote' => env('VOICE_AI_STATE_REMOTE', 'open'),
        'state_on_site' => env('VOICE_AI_STATE_ON_SITE', 'In lavorazione'),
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
