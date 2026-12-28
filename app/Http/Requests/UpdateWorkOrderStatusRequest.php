<?php

namespace App\Http\Requests;

use App\Models\WorkOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkOrderStatusRequest extends FormRequest
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TRANSITIONS = [
        'scheduled' => ['in_progress', 'cancelled'],
        'in_progress' => ['scheduled', 'completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function authorize(): bool
    {
        // Nessun middleware 'permission:...' sulla rotta: il permesso
        // richiesto dipende dallo stato di destinazione (move_status vs
        // complete) - controllato dentro WorkOrdersController::updateStatus().
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var WorkOrder|null $workOrder */
        $workOrder = $this->route('workOrder');
        $allowedStatuses = $workOrder === null
            ? ['scheduled', 'in_progress', 'completed', 'cancelled']
            : self::ALLOWED_TRANSITIONS[$workOrder->status] ?? [];

        return [
            'status' => [
                'required',
                Rule::in($allowedStatuses === [] ? ['terminal_status'] : $allowedStatuses),
            ],
        ];
    }
}
