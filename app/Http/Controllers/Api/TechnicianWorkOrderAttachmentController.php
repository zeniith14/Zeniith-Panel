<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use App\Services\WorkOrderFolderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicianWorkOrderAttachmentController extends Controller
{
    public function store(Request $request, WorkOrder $workOrder, WorkOrderFolderService $folders): JsonResponse
    {
        abort_unless($workOrder->technician_id === $request->user()->id, 404);
        $data = $request->validate(['photo' => ['required', 'image', 'max:10240'], 'event_id' => ['nullable', 'integer', 'exists:work_order_field_events,id']]);
        if (isset($data['event_id'])) {
            abort_unless($workOrder->fieldEvents()->whereKey($data['event_id'])->exists(), 404);
        }

        $attachment = $folders->archivePhoto($workOrder, $request->file('photo'), $request->user(), $data['event_id'] ?? null);

        return response()->json(['data' => ['id' => $attachment->id]], 201);
    }
}
