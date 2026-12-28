<?php

namespace Modules\Helpdesk\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MessageRequest extends FormRequest
{
    /** Formati ammessi, per gli allegati caricati e per quelli ricevuti via email. */
    public const FILE_RULES = ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,txt,log,csv,doc,docx,xls,xlsx,zip'];

    public function authorize(): bool
    {
        // Spostare di stato è un permesso a parte, anche se lo si fa rispondendo.
        return ! $this->filled('stage_id') || $this->user()->can('tickets.update');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['reply', 'note', 'customer'])],
            'body' => ['required', 'string', 'max:20000'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'send_email' => ['sometimes', 'boolean'],
            'stage_id' => ['nullable', 'integer', 'exists:helpdesk_stages,id'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => self::FILE_RULES,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required' => 'Scrivi un testo.',
            'body.max' => 'Il testo può avere al massimo 20.000 caratteri.',
            'minutes.*' => 'Indica i minuti lavorati, da 1 a 1440.',
            'files.max' => 'Puoi allegare al massimo 10 file.',
            'files.*.max' => 'Ogni file può pesare al massimo 10 MB.',
            'files.*.mimes' => 'Formato non ammesso: usa immagini, PDF, testo, Office o ZIP.',
        ];
    }
}
