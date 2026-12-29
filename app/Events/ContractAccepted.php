<?php

namespace App\Events;

use App\Models\DocumentVersion;
use Illuminate\Foundation\Events\Dispatchable;

/** Il cliente ha accettato un contratto. */
class ContractAccepted
{
    use Dispatchable;

    public function __construct(
        public readonly DocumentVersion $version,
        public readonly string $signerName,
        public readonly string $signerEmail,
    ) {}
}
