<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAlertWorkOrderRequest;
use App\Models\CustomerSite;
use App\Models\SystemAlert;
use App\Models\WorkOrder;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class SystemAlertWorkOrderController extends Controller
{
    public function store(StoreAlertWorkOrderRequest $request, SystemAlert $systemAlert): RedirectResponse
    {
        abort_unless($request->user()?->can('work_orders.assign'), 403);
        $validated = $request->validated();

        $workOrder = DB::transaction(function () use ($request, $systemAlert, $validated): WorkOrder {
            $lockedAlert = SystemAlert::query()
                ->lockForUpdate()
                ->findOrFail($systemAlert->id);

            abort_unless($lockedAlert->status === 'open', 409);
            abort_unless(CustomerSite::query()
                ->whereKey($validated['customer_site_id'])
                ->where('customer_id', $lockedAlert->customer_id)
                ->exists(), 404);

            $workOrder = WorkOrder::query()->create([
                'customer_site_id' => $validated['customer_site_id'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? $lockedAlert->message,
                'scheduled_start' => LocalDate::wallClock(),
                'scheduled_end' => LocalDate::wallClock()->addHour(),
                'status' => 'scheduled',
                'priority' => $lockedAlert->severity === 'critical' ? 'urgent' : 'high',
                'technician_id' => $validated['technician_id'] ?? null,
                'assigned_by_id' => $request->user()->id,
            ]);
            $lockedAlert->update(['status' => 'converted', 'work_order_id' => $workOrder->id]);

            return $workOrder;
        });

        return redirect()->route('clients.show', $systemAlert->customer_id)->with('status', "Attività #{$workOrder->id} creata dall'alert.");
    }
}
