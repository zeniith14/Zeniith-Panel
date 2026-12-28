<?php

namespace App\Support\CustomerRecord;

/** Un collegamento con contatore in cima alla scheda cliente (es. "Fatture 8, 1 scaduta"). */
final readonly class CustomerCounter
{
    public function __construct(
        public string $label,
        public string $icon,
        public int $count,
        public string $url,
        public ?string $detail = null,
        public bool $alert = false,
        public int $order = 50,
    ) {}
}
