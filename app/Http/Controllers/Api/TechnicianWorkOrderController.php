<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use App\Services\WorkOrderAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TechnicianWorkOrderController extends Controller
{
    private const EVENT_TYPES = ['check_in', 'location', 'taken_over', 'destination_set', 'departed', 'arrived', 'site_photo', 'operable', 'not_operable', 'started', 'progress_photo', 'paused', 'resumed', 'physical_test', 'functional_test', 'test_photo', 'customer_signature', 'completed', 'rescheduled'];

    public function __construct(private readonly WorkOrderAuditLog $audit) {}

    public function index(Request $request): JsonResponse
    {
        $orders = WorkOrder::query()->where('technician_id', $request->user()->id)
            ->with(['site.customer', 'operationTemplate.materials', 'materialChecks'])->orderBy('scheduled_start')->get();

        return response()->json(['data' => $orders->map(fn (WorkOrder $workOrder) => $this->serialize($workOrder))]);
    }

    public function show(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->ensureAssignedTo($request, $workOrder);
        $workOrder->load(['site.customer', 'operationTemplate.materials', 'materialChecks', 'fieldEvents']);

        return response()->json(['data' => $this->serialize($workOrder)]);
    }

    public function updateMaterials(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->ensureAssignedTo($request, $workOrder);
        $data = $request->validate(['material_ids' => ['required', 'array'], 'material_ids.*' => ['integer']]);
        $templateMaterialIds = $workOrder->operationTemplate?->materials()->pluck('id')->all() ?? [];
        abort_unless(array_diff($data['material_ids'], $templateMaterialIds) === [], 422, 'Un materiale non appartiene alla lavorazione.');

        DB::transaction(function () use ($workOrder, $data, $request): void {
            foreach ($data['material_ids'] as $materialId) {
                $workOrder->materialChecks()->updateOrCreate(['work_order_operation_material_id' => $materialId], ['checked_by_id' => $request->user()->id, 'checked_at' => now()]);
            }
        });

        return response()->json(['data' => ['materials_confirmed' => true]]);
    }

    public function storeEvent(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->ensureAssignedTo($request, $workOrder);
        $data = $request->validate(['type' => ['required', 'string', Rule::in(self::EVENT_TYPES)], 'note' => ['nullable', 'string', 'max:5000'], 'payload' => ['nullable', 'array'], 'occurred_at' => ['nullable', 'date']]);
        $this->ensureTransitionIsAllowed($workOrder, $data['type']);

        $event = DB::transaction(function () use ($workOrder, $request, $data) {
            $event = $workOrder->fieldEvents()->create(['user_id' => $request->user()->id, ...$data, 'occurred_at' => $data['occurred_at'] ?? now()]);
            $this->applyEventState($workOrder, $data['type'], $data['payload'] ?? []);
            $this->audit->record($workOrder, 'field_'.$data['type'], [], $request->user());

            return $event;
        });

        return response()->json(['data' => ['id' => $event->id, 'field_status' => $workOrder->fresh()->field_status]], 201);
    }

    private function ensureAssignedTo(Request $request, WorkOrder $workOrder): void
    {
        abort_unless($workOrder->technician_id === $request->user()->id, 404);
    }

    private function ensureTransitionIsAllowed(WorkOrder $workOrder, string $type): void
    {
        $requiredStatus = match ($type) {
            'taken_over' => 'checked_in', 'destination_set' => 'taken_over', 'departed' => 'destination_set', 'arrived' => 'departed',
            'site_photo', 'operable', 'not_operable' => 'arrived', 'started' => 'operable',
            'progress_photo', 'paused', 'physical_test', 'functional_test', 'test_photo', 'customer_signature', 'completed' => 'working', 'resumed' => 'paused', default => null,
        };
        abort_unless($requiredStatus === null || $workOrder->field_status === $requiredStatus, 422, 'Passaggio non disponibile in questo momento.');
    }

    /** @param array<string, mixed> $payload */
    private function applyEventState(WorkOrder $workOrder, string $type, array $payload): void
    {
        $now = now();
        $changes = match ($type) {
            'check_in' => ['field_status' => 'checked_in'], 'taken_over' => ['field_status' => 'taken_over', 'taken_over_at' => $now],
            'destination_set' => ['field_status' => 'destination_set', 'destination' => $payload['destination'] ?? $workOrder->destination],
            'departed' => ['field_status' => 'departed', 'departed_at' => $now],
            'arrived' => ['field_status' => 'arrived', 'arrived_at' => $now], 'operable' => ['field_status' => 'operable'],
            'not_operable', 'rescheduled' => ['field_status' => 'rescheduled'],
            'started', 'resumed' => ['field_status' => 'working', 'operation_started_at' => $workOrder->operation_started_at ?? $now, 'paused_at' => null, 'status' => 'in_progress'],
            'paused' => ['field_status' => 'paused', 'paused_at' => $now],
            'completed' => ['field_status' => 'completed', 'operation_closed_at' => $now, 'status' => 'completed'], default => [],
        };
        if ($changes !== []) {
            $workOrder->update($changes);
        }
    }

    /** @return array<string, mixed> */
    private function serialize(WorkOrder $workOrder): array
    {
        return ['id' => $workOrder->id, 'code' => $workOrder->code, 'title' => $workOrder->title, 'description' => $workOrder->description, 'field_status' => $workOrder->field_status, 'scheduled_start' => $workOrder->scheduled_start?->toIso8601String(), 'destination' => $workOrder->destination, 'site' => $workOrder->site?->only(['name', 'address']), 'customer' => $workOrder->site?->customer?->only(['name']), 'materials' => $workOrder->operationTemplate?->materials->map(fn ($material) => ['id' => $material->id, 'name' => $material->name, 'quantity' => $material->quantity, 'required' => $material->is_required, 'checked' => $workOrder->materialChecks->contains('work_order_operation_material_id', $material->id)])->values() ?? []];
    }
}
