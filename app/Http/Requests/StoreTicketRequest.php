<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreTicketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Non più obbligatorio scegliere un cliente del gestionale: un
            // ticket può riguardare anche chi non è (ancora) un cliente
            // registrato - in quel caso serve però un'email scritta a mano,
            // vedi 'customer_email' sotto (Zammad ha comunque bisogno di un
            // contatto a cui agganciare il ticket).
            'customer_id' => ['nullable', 'integer', 'exists:customers,id', 'required_without:customer_email'],
            'customer_email' => ['nullable', 'email', 'max:255', 'required_without:customer_id'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'group' => ['required', 'string', 'max:255'],
            'priority' => ['required', 'string', 'max:255'],
            'internal' => ['nullable', 'boolean'],
        ];
    }
}
