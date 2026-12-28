<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreCustomerFileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                File::types([
                    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods',
                    'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'txt', 'csv', 'md', 'zip',
                ])->max('100mb'),
            ],
            'name' => ['nullable', 'string', 'max:255', 'regex:/\S/u', 'not_regex:/^\.{1,2}$/'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
