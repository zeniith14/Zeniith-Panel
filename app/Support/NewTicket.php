<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;

/** Richiesta di apertura di un ticket da un punto qualsiasi del core. */
final readonly class NewTicket
{
    /**
     * @param  string  $channel  Da dove arriva la richiesta (es. 'voice').
     * @param  string|null  $type  Nome della tipologia, confrontato con quelle configurate.
     * @param  'remote'|'on_site'|null  $interventionMode
     * @param  array{name: string, content: string}|null  $textAttachment
     */
    public function __construct(
        public string $title,
        public string $description,
        public string $channel,
        public ?Customer $customer = null,
        public ?CustomerSite $site = null,
        public ?User $assignee = null,
        public ?string $type = null,
        public ?string $interventionMode = null,
        public ?array $textAttachment = null,
    ) {}
}
