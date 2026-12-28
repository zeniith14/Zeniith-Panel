<?php

namespace App\Support\CustomerRecord;

use Carbon\CarbonInterface;

/** Una riga della cronologia del cliente. "key" è unica tra tutte le fonti. */
final readonly class CustomerEvent
{
    public function __construct(
        public string $key,
        public string $icon,
        public string $title,
        public CarbonInterface $at,
        public ?string $text = null,
        public ?string $author = null,
        public ?string $body = null,
        public ?string $url = null,
    ) {}

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return [...get_object_vars($this), 'at' => $this->at->toIso8601String()];
    }
}
