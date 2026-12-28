<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAuditReportRequest extends FormRequest
{
    /**
     * L'autorizzazione è già garantita dal middleware 'audit.token' sulla rotta.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'generated_at' => ['required', 'date'],
            'email_sent_at' => ['nullable', 'date'],
            'email_send_error' => ['nullable', 'string'],
            'modules_run' => ['nullable', 'string'], // JSON string, es. '["zabbix","osint"]'
            'findings' => ['nullable', 'string', 'max:2000000'], // JSON string: dato grezzo per la revisione
            'active_problems_count' => ['nullable', 'integer', 'min:0'],
            'ssl_warning_count' => ['nullable', 'integer', 'min:0'],
            'ssl_error_count' => ['nullable', 'integer', 'min:0'],
            'spf_missing' => ['nullable', 'boolean'],
            'dmarc_missing' => ['nullable', 'boolean'],
            'dnsbl_listed_count' => ['nullable', 'integer', 'min:0'],
            'html_file' => ['nullable', 'file', 'mimes:html,htm', 'max:5120'],
            'pdf_file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }
}
