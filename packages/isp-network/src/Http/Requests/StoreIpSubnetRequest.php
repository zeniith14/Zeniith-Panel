<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\IpSubnet;
use Modules\IspNetwork\Support\Network\Cidr;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Subnet operativa: una rete ricavata da un blocco, annunciata da un BRAS, da cui si
 * assegnano IP e subnet ai clienti. Le subnet cliente nascono solo dall'assegnazione.
 */
class StoreIpSubnetRequest extends FormRequest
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
            'ip_block_id' => ['required', 'integer', 'exists:ip_blocks,id'],
            'cidr' => ['required', 'string', 'max:43', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Cidr::isValid((string) $value)) {
                    $fail('Inserisci una subnet IPv4 in formato CIDR valido.');
                }
            }],
            'gateway' => ['nullable', 'ipv4'],
            'vlan_id' => ['nullable', 'integer', 'between:1,4094'],
            'network_access_server_id' => ['nullable', 'integer', 'exists:network_access_servers,id'],
            'network_kit_id' => ['nullable', 'integer', 'exists:network_kits,id'],
            'announcer' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['free', 'reserved'])],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['ip_block_id', 'cidr', 'gateway'])) {
                return;
            }

            $subnet = Cidr::parse((string) $this->input('cidr'));
            $block = IpBlock::query()->find($this->integer('ip_block_id'));
            if ($block === null || ! Cidr::parse($block->cidr)->contains($subnet)) {
                $validator->errors()->add('cidr', 'La subnet deve essere contenuta nel blocco IP selezionato.');

                return;
            }

            $gateway = $this->input('gateway');
            if (filled($gateway) && ! $subnet->containsAddress($gateway)) {
                $validator->errors()->add('gateway', 'Il gateway deve stare dentro la subnet.');
            }

            $overlapping = IpSubnet::query()->operational()->where('ip_block_id', $block->id)
                ->when($this->route('subnet'), fn ($q, $current) => $q->whereKeyNot($current->id))
                ->pluck('cidr')->first(fn (string $other) => Cidr::isValid($other) && Cidr::parse($other)->overlaps($subnet));
            if ($overlapping !== null) {
                $validator->errors()->add('cidr', "La subnet si sovrappone alla subnet operativa {$overlapping}.");
            }
        }];
    }
}
