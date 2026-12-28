<?php

namespace App\Support\CustomerRecord\Sources;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Services\WorkOrderVisibilityService;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Illuminate\Database\Eloquent\Builder;

/** Ordini di lavoro, sempre dentro il perimetro di visibilità dell'utente. */
final class WorkOrdersSource implements CustomerRecordSource
{
    public function __construct(private readonly WorkOrderVisibilityService $visibility) {}

    public function permission(): ?string
    {
        return 'work_orders.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $open = $this->visibleOrders($customer, $user)->whereIn('status', ['scheduled', 'in_progress'])->count();

        return [new CustomerCounter(
            label: 'Ordini di lavoro',
            icon: 'document',
            count: $this->visibleOrders($customer, $user)->count(),
            url: route('work-orders.index', ['customer_id' => $customer->id]),
            detail: match ($open) {
                0 => null,
                1 => '1 aperto',
                default => "{$open} aperti",
            },
            order: 30,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        return WorkOrderLog::query()
            ->whereIn('work_order_id', $this->visibleOrders($customer, $user)->select('id'))
            // I contratti generati da un ordine arrivano già da DocumentsSource.
            ->where('action', '!=', 'contract_generated')
            ->with(['workOrder:id,title', 'user:id,name'])
            ->latest('id')->limit($limit)->get()
            ->map(fn (WorkOrderLog $log): CustomerEvent => new CustomerEvent(
                key: "work-order-log-{$log->id}",
                icon: 'document',
                title: $log->label(),
                at: $log->created_at,
                text: collect([$log->workOrder->title, $log->action === 'created' ? null : $log->describe()])->filter()->implode(': '),
                author: $log->user?->name,
                url: route('work-orders.show', $log->work_order_id),
            ));
    }

    /** @return Builder<WorkOrder> */
    private function visibleOrders(Customer $customer, User $user): Builder
    {
        return $this->visibility->queryFor($user)->whereIn('customer_site_id', $customer->sites()->select('id'));
    }
}
