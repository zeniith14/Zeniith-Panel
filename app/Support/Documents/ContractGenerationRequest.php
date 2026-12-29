<?php

namespace App\Support\Documents;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;

final readonly class ContractGenerationRequest
{
    /** @param  array<int, array<string, mixed>>  $lines  Se mancano si tengono quelle della versione precedente o del preventivo di origine. */
    public function __construct(
        public DocumentTemplate $template,
        public SiteAssignment $assignment,
        public User $operator,
        public ?WorkOrder $workOrder = null,
        public ?Document $sourceQuote = null,
        public array $lines = [],
    ) {}
}
