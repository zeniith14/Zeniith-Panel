<?php

namespace App\Support\Documents;

use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\User;

final readonly class QuoteGenerationRequest
{
    /**
     * @param  array<string, string>  $manualValues  Valori compilati a mano dall'operatore, indicizzati per chiave del placeholder (es. 'offer.name' => 'Fibra 1G').
     * @param  string  $documentType  'quote' (preventivo) o 'purchase_order' (ordine di acquisto) - stesso motore di generazione, stesso set di placeholder, cambia solo la numerazione e l'etichetta.
     */
    public function __construct(
        public DocumentTemplate $template,
        public CustomerSite $site,
        public User $operator,
        public array $manualValues = [],
        public string $documentType = 'quote',
    ) {}
}
