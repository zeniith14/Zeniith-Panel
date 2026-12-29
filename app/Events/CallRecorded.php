<?php

namespace App\Events;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Una telefonata con l'esterno. La annuncia chi parla col centralino; chi
 * tiene le conversazioni la registra.
 */
final class CallRecorded
{
    use Dispatchable;

    public function __construct(
        public readonly string $externalId,
        public readonly string $phone,
        public readonly bool $incoming,
        public readonly CarbonInterface $startedAt,
        public readonly int $seconds,
        public readonly bool $answered = true,
        public readonly ?string $extension = null,
    ) {}
}
