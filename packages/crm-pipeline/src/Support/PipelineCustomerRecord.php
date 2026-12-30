<?php

namespace Modules\CrmPipeline\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Database\Eloquent\Builder;
use Modules\CrmPipeline\Models\Lead;
use Modules\CrmPipeline\Models\LeadActivity;

/** La trattativa da cui è nato il cliente, con la sua storia. */
final class PipelineCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'leads.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $leads = $this->visible($customer, $user)->latest('id')->get(['id', 'estimated_value']);

        return [new CustomerCounter(
            label: 'Trattative',
            icon: 'trending-up',
            count: $leads->count(),
            // Con una sola trattativa si apre direttamente quella.
            url: route('leads.index', $leads->count() === 1 ? ['lead' => $leads->first()->id] : []),
            detail: $leads->sum('estimated_value') > 0 ? number_format((float) $leads->sum('estimated_value'), 0, ',', '.').' €' : null,
            order: 10,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from LeadActivity::query()
            ->whereIn('lead_id', $this->visible($customer, $user)->select('id'))
            ->with('author:id,name')->latest('id')->limit($limit)->get()
            ->map(fn (LeadActivity $activity): CustomerEvent => new CustomerEvent(
                key: "lead-activity-{$activity->id}",
                icon: 'trending-up',
                title: $activity->type === 'note' ? 'Nota sulla trattativa' : 'Trattativa',
                at: $activity->created_at,
                text: $activity->type === 'note' ? null : $activity->content,
                author: $activity->author?->name,
                body: $activity->type === 'note' ? $activity->content : null,
                url: route('leads.index', ['lead' => $activity->lead_id]),
            ));

        yield from $this->visible($customer, $user)->latest('id')->limit($limit)->get()
            ->map(fn (Lead $lead): CustomerEvent => new CustomerEvent(
                key: "lead-{$lead->id}",
                icon: 'trending-up',
                title: 'Trattativa aperta',
                at: $lead->created_at,
                text: $lead->source,
                url: route('leads.index', ['lead' => $lead->id]),
            ));
    }

    /** @return Builder<Lead> */
    private function visible(Customer $customer, User $user): Builder
    {
        return app(RecordVisibility::class)->scope(Lead::query()->where('customer_id', $customer->id), $user, 'leads');
    }
}
