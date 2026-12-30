<?php

namespace Modules\CrmPipeline\Http\Requests;

use App\Support\Visibility\RecordVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Le regole di un lead, uguali in creazione e in modifica. */
abstract class SaveLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:leads.*'.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ids = app(RecordVisibility::class)->userIds($this->user(), 'leads');

        return [
            'priority' => ['nullable', 'integer', 'between:0,3'],
            'company_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'source' => ['nullable', 'string', 'max:255'],
            'estimated_value' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'expected_close_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id', ...($ids === null ? [] : [Rule::in($ids)])],
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): array
    {
        $data = parent::validated();
        if (array_key_exists('priority', $data)) {
            $data['priority'] = (int) $data['priority'];
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['owner_id.in' => 'Puoi affidare il lead solo a te o a chi è nella tua squadra.'];
    }
}
