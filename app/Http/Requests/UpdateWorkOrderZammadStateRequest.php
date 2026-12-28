<?php

namespace App\Http\Requests;

use App\Support\Zammad\WorkOrderStates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkOrderZammadStateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Il permesso dipende dallo stato (chiuso/annullato vs altri): vedi
        // WorkOrdersController::updateZammadState().
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'zammad_state' => ['required', Rule::in(WorkOrderStates::ZAMMAD)],
        ];
    }
}
