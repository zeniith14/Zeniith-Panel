<?php

namespace Modules\Subscriptions\Http\Requests;

use App\Support\LocalDate;
use App\Support\Sales\LineRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Subscriptions\Models\Subscription;

class SubscriptionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'lines' => LineRules::withoutBlankRows($this->input('lines')),
            'auto_renew' => $this->boolean('auto_renew'),
            'auto_issue' => $this->boolean('auto_issue'),
            'auto_send' => $this->boolean('auto_send'),
            'align_to_calendar' => $this->boolean('align_to_calendar'),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['auto_send.declined' => 'Per inviare la fattura da sola attiva anche «Emetti subito la fattura».'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $subscription = $this->route('subscription');
        $customerId = $subscription?->customer_id ?? $this->integer('customer_id');

        return [
            // Cliente, periodicità e data di partenza si scelgono solo alla creazione.
            ...$subscription === null ? [
                'customer_id' => ['required', 'exists:customers,id'],
                'align_to_calendar' => ['boolean'],
                'period' => ['required', Rule::in(array_keys(Subscription::PERIODS))],
                'start_date' => ['required', 'date', 'after_or_equal:'.LocalDate::today()->subYear()->toDateString()],
            ] : [],
            'customer_site_id' => ['nullable', Rule::exists('customer_sites', 'id')->where('customer_id', $customerId)],
            'name' => ['required', 'string', 'max:150'],
            'end_date' => ['nullable', 'date', 'after_or_equal:'.($subscription?->start_date->toDateString() ?? $this->input('start_date', 'today'))],
            'auto_renew' => ['boolean'],
            'auto_issue' => ['boolean'],
            // Si spedisce solo una fattura emessa.
            'auto_send' => ['boolean', ...$this->boolean('auto_issue') ? [] : ['declined']],
            'payment_days' => ['required', 'integer', 'between:0,365'],
            'notice_days' => ['required', 'integer', 'between:0,365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...LineRules::rules(),
            'lines' => ['required', 'array', 'max:200'],
        ];
    }
}
