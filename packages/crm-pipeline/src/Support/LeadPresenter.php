<?php

namespace Modules\CrmPipeline\Support;

use Modules\CrmPipeline\Models\Lead;

/** Il lead come lo legge la pagina React. */
final class LeadPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Lead $lead): array
    {
        $lead->loadMissing(['owner:id,name', 'nextTodo']);

        if ($lead->activities_count === null) {
            $lead->loadCount('activities');
        }

        return [
            'id' => $lead->id,
            'company_name' => $lead->company_name,
            'contact_name' => $lead->contact_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'source' => $lead->source,
            'stage' => $lead->stage,
            'priority' => (int) $lead->priority,
            'stage_changed_at' => $lead->stage_changed_at?->toIso8601String(),
            'estimated_value' => $lead->estimated_value === null ? null : (float) $lead->estimated_value,
            'expected_close_date' => $lead->expected_close_date?->toDateString(),
            'notes' => $lead->notes,
            'lost_reason' => $lead->lost_reason,
            'owner' => $lead->owner?->only(['id', 'name']),
            'customer_url' => $lead->customer_id ? route('clients.show', $lead->customer_id) : null,
            'converted' => $lead->isConverted(),
            'activities_count' => $lead->activities_count,
            'next_todo' => $lead->nextTodo === null ? null : [
                'type' => $lead->nextTodo->type,
                'summary' => $lead->nextTodo->summary,
                'due_date' => $lead->nextTodo->due_date->toDateString(),
            ],
        ];
    }
}
