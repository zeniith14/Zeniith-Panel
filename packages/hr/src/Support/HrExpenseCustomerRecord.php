<?php

namespace Modules\Hr\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Hr\Models\ExpenseReport;

/** Note spese addebitate o collegate a un cliente nella scheda cliente. */
final class HrExpenseCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'hr.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $count = ExpenseReport::query()->where('customer_id', $customer->id)->count();
        if ($count === 0) {
            return [];
        }

        return [new CustomerCounter(
            label: 'Note spese',
            icon: 'receipt',
            count: $count,
            url: route('hr.expenses.index', ['customer_id' => $customer->id]),
            order: 75,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from ExpenseReport::query()
            ->where('customer_id', $customer->id)
            ->with('employee:id,first_name,last_name')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (ExpenseReport $report): CustomerEvent => new CustomerEvent(
                key: "hr-expense-{$report->id}",
                icon: 'receipt',
                title: "Nota spese {$report->code} — ".(ExpenseReport::STATUSES[$report->status] ?? $report->status),
                at: $report->submitted_at ?? $report->created_at,
                text: "{$report->title}, ".number_format((float) $report->total_amount, 2, ',', '.').' €',
                author: $report->employee?->fullName(),
                url: route('hr.expenses.show', $report),
            ));
    }
}
