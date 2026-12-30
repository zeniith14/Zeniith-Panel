<?php

namespace Modules\Projects\Support;

use App\Models\WorkOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Le ore degli interventi, lette dagli orari di avvio e chiusura registrati
 * sul campo: non si ricopiano nei fogli ore e non si fatturano da qui.
 */
final class WorkOrderHours
{
    /**
     * @param  list<int>|null  $userIds  null = tutti
     * @return Collection<int, array{user_id: int, date: string, hours: float, label: string, url: string|null}>
     */
    public function between(?array $userIds, string $from, string $to): Collection
    {
        $zone = config('app.display_timezone');

        return WorkOrder::query()->whereNotNull('technician_id')->whereNotNull('operation_started_at')->whereNotNull('operation_closed_at')
            ->when($userIds !== null, fn ($query) => $query->whereIn('technician_id', $userIds))
            // Un giorno di margine per il fuso, poi si filtra sulla data locale.
            ->whereDate('operation_started_at', '>=', date('Y-m-d', strtotime("{$from} -1 day")))
            ->whereDate('operation_started_at', '<=', date('Y-m-d', strtotime("{$to} +1 day")))
            ->orderBy('operation_started_at')->get()->toBase()
            ->map(fn (WorkOrder $order): array => [
                'user_id' => (int) $order->technician_id,
                'date' => $order->operation_started_at->copy()->setTimezone($zone)->toDateString(),
                'hours' => round(max(0, $order->operation_started_at->diffInMinutes($order->operation_closed_at)) / 60, 2),
                'label' => trim("{$order->code} {$order->title}"),
                'url' => Route::has('work-orders.show') ? route('work-orders.show', $order) : null,
            ])
            ->filter(fn (array $row): bool => $row['date'] >= $from && $row['date'] <= $to && $row['hours'] > 0)
            ->values();
    }
}
