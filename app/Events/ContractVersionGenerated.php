<?php

namespace App\Events;

use App\Models\DocumentVersion;
use Illuminate\Foundation\Events\Dispatchable;

class ContractVersionGenerated
{
    use Dispatchable;

    public function __construct(public readonly DocumentVersion $version) {}
}
