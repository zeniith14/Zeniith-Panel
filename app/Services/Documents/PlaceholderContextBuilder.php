<?php

namespace App\Services\Documents;

use App\Models\SiteAssignment;

/**
 * Costruisce il contesto dati (array annidato) da cui i placeholder leggono
 * tramite il loro percorso `source`. Non espone mai la password PPPoE.
 */
class PlaceholderContextBuilder
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function build(SiteAssignment $assignment): array
    {
        $hasIpAssignment = $assignment->isRelation('ipAssignment');
        $assignment->loadMissing(array_filter([
            'site.customer',
            'servicePlan',
            $hasIpAssignment ? 'ipAssignment.ipAddress' : null,
        ]));
        $site = $assignment->site;
        $customer = $site->customer;
        $plan = $assignment->servicePlan;
        $ip = $hasIpAssignment ? $assignment->ipAssignment : null;

        return [
            'customer' => [
                'name' => $customer->name,
                'vat_number' => $customer->vat_number,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ],
            'site' => [
                'name' => $site->name,
                'address' => $site->address,
                'city' => $site->city,
                'province' => $site->province,
                'postal_code' => $site->postal_code,
                'full_address' => $site->fullAddress(),
            ],
            'offer' => [
                'name' => $plan?->name ?? $assignment->label,
                'service_type' => $assignment->service_type,
                'bandwidth_down_mbps' => $plan?->bandwidth_down_mbps,
                'bandwidth_up_mbps' => $plan?->bandwidth_up_mbps,
                'monthly_price' => $plan !== null ? number_format((float) $plan->monthly_price, 2, ',', '.') : null,
            ],
            'network' => [
                'connection_type' => $ip?->connection_type,
                'pppoe_username' => $ip?->pppoe_username,
                'ip_address' => $ip?->ipAddress?->address,
                'vlan_id' => $assignment->vlan_id,
            ],
        ];
    }
}
