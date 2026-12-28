<?php

namespace App\Support\Documents;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;

final readonly class ContractGenerationRequest
{
    public function __construct(
        public DocumentTemplate $template,
        public SiteAssignment $assignment,
        public User $operator,
        public ?WorkOrder $workOrder = null,
        public ?Document $sourceQuote = null,
    ) {}
}
