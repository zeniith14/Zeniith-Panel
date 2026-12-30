<?php

namespace Modules\CrmPipeline\Support;

use App\Contracts\LeadIntake;
use Modules\CrmPipeline\Models\CrmStage;
use Modules\CrmPipeline\Models\Lead;

final class WebLeadIntake implements LeadIntake
{
    public function capture(string $name, string $email, ?string $phone, ?string $company, string $source, string $message): void
    {
        Lead::query()->create([
            'company_name' => $company ?: $name, 'contact_name' => $name, 'email' => $email, 'phone' => $phone, 'source' => $source,
            'stage' => CrmStage::query()->ordered()->value('key'), 'stage_changed_at' => now(), 'notes' => $message,
        ]);
    }
}
