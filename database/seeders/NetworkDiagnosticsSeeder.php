<?php

namespace Database\Seeders;

use App\Models\CustomerSite;
use Illuminate\Database\Seeder;

class NetworkDiagnosticsSeeder extends Seeder
{
    /**
     * Configura i parametri di rete (Zabbix/RADIUS) solo su un
     * sottoinsieme delle SEDI (non più dei clienti: un cliente con più
     * sedi ha PC diversi in luoghi diversi), lasciando le altre "base"
     * (solo indirizzo) - per poter testare subito sia il caso "sede senza
     * diagnostica" sia "sede completamente configurata".
     */
    public function run(): void
    {
        $configured = CustomerSite::inRandomOrder()->limit(6)->get();

        foreach ($configured as $index => $site) {
            $site->update([
                'zabbix_url' => 'https://zabbix.example.com/api_jsonrpc.php',
                'zabbix_host_group' => 'sede-'.$site->id,
                'zabbix_auth_token' => bin2hex(random_bytes(16)), // token fittizio, verrà cifrato dal cast del Model
                'radius_username' => 'zn-sede-'.($index + 1).'@zeniith',
            ]);
        }
    }
}
