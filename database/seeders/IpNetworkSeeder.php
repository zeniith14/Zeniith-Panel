<?php

namespace Database\Seeders;

use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\IpSubnet;
use Illuminate\Database\Seeder;

class IpNetworkSeeder extends Seeder
{
    public function run(): void
    {
        // Un blocco pubblico (IP statici clienti) e un pool CGNAT (linee
        // PPPoE dinamiche), coerenti con un ISP FTTH/FWA reale.
        $publicBlock = IpBlock::create([
            'name' => 'Blocco pubblico Esempio',
            'cidr' => '203.0.113.0/22',
            'type' => 'public',
            'description' => 'Range pubblico assegnato dall\'upstream per IP statici clienti.',
        ]);

        IpBlock::create([
            'name' => 'Pool CGNAT PPPoE',
            'cidr' => '100.64.10.0/24',
            'type' => 'cgnat',
            'description' => 'Pool privato per le linee PPPoE senza IP pubblico dedicato.',
        ]);

        // 4 sottoreti /29 (6 IP utili ciascuna) nel blocco pubblico.
        $addresses = collect();

        foreach (range(0, 3) as $i) {
            $base = $i * 8;

            $subnet = IpSubnet::create([
                'ip_block_id' => $publicBlock->id,
                'cidr' => "203.0.113.{$base}/29",
                'gateway' => '203.0.113.'.($base + 1),
                'vlan_id' => 100 + $i,
                'description' => null,
            ]);

            // .0 rete, .1 gateway, .2-.6 clienti, .7 broadcast.
            IpAddress::create([
                'ip_subnet_id' => $subnet->id,
                'address' => '203.0.113.'.($base + 1),
                'type' => 'gateway',
                'status' => 'reserved',
            ]);

            foreach (range(2, 6) as $host) {
                $addresses->push(IpAddress::create([
                    'ip_subnet_id' => $subnet->id,
                    'address' => '203.0.113.'.($base + $host),
                    'type' => 'customer',
                    'status' => 'free',
                ]));
            }
        }

        // Assegna una connessione a un sottoinsieme di sedi: alcune con IP
        // statico (consumando il pool sopra), la maggior parte in PPPoE.
        $sites = CustomerSite::all()->random(min(25, CustomerSite::count()));
        $freeAddresses = $addresses->shuffle()->values();
        $nextFreeIndex = 0;

        foreach ($sites as $site) {
            $connectionType = fake()->randomElement(['pppoe', 'pppoe', 'pppoe', 'static_ip', 'dhcp']);

            if ($connectionType === 'static_ip' && $nextFreeIndex < $freeAddresses->count()) {
                $ip = $freeAddresses[$nextFreeIndex++];
                $ip->update(['status' => 'assigned']);

                IpAssignment::create([
                    'customer_site_id' => $site->id,
                    'ip_address_id' => $ip->id,
                    'connection_type' => 'static_ip',
                    'pppoe_username' => null,
                    'pppoe_password' => null,
                    'status' => 'active',
                    'assigned_at' => fake()->dateTimeBetween('-1 year', '-1 week'),
                ]);

                continue;
            }

            IpAssignment::create([
                'customer_site_id' => $site->id,
                'ip_address_id' => null,
                'connection_type' => $connectionType,
                'pppoe_username' => $connectionType === 'pppoe' ? 'zn'.fake()->unique()->numerify('######') : null,
                'pppoe_password' => $connectionType === 'pppoe' ? fake()->regexify('[A-Za-z0-9]{10}') : null,
                'status' => fake()->randomElement(['active', 'active', 'active', 'suspended']),
                'assigned_at' => fake()->dateTimeBetween('-1 year', '-1 week'),
            ]);
        }
    }
}
