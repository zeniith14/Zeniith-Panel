<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkWorkOrderTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'zammad_ticket_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
