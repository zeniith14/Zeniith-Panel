<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Support\Network\Cidr;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreIpBlockRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'cidr' => ['required', 'string', 'max:43', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Cidr::isValid((string) $value)) {
                    $fail('Inserisci una rete IPv4 in formato CIDR valido.');
                }
            }],
            'type' => ['required', Rule::in(['public', 'cgnat', 'private'])],
            'source_type' => ['nullable', Rule::in(array_keys(IpBlock::SOURCE_TYPES))],
            'source_name' => ['nullable', 'string', 'max:255'],
            'announcer' => ['nullable', 'string', 'max:255'],
            'access_kit' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'planned', 'retired'])],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('cidr')) {
                return;
            }

            $cidr = Cidr::parse((string) $this->input('cidr'));
            $overlapping = IpBlock::query()->when($this->route('block'), fn ($q, $block) => $q->whereKeyNot($block->id))
                ->pluck('cidr')->first(fn (string $other) => Cidr::isValid($other) && Cidr::parse($other)->overlaps($cidr));
            if ($overlapping !== null) {
                $validator->errors()->add('cidr', "La rete si sovrappone al blocco esistente {$overlapping}.");
            }
        }];
    }
}
