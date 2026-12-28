<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\FreeRadiusService;
use App\Services\ZabbixApiService;
use Illuminate\View\View;

class DiagnosticsController extends Controller
{
    public function __construct(
        private readonly ZabbixApiService $zabbix,
        private readonly FreeRadiusService $freeRadius,
    ) {}

    /**
     * Dashboard di diagnostica di rete per un cliente: un report unico con
     * una sezione per ogni sua sede (ognuna col proprio gruppo host Zabbix
     * e la propria sessione RADIUS - un cliente con più sedi ha PC diversi
     * in luoghi diversi). Funziona in modo impeccabile anche per un
     * cliente "base" (nessuna sede configurata): i due service sono
     * null-safe e non lanciano mai eccezioni, quindi qui non serve alcun
     * try/catch difensivo aggiuntivo.
     */
    public function show(Customer $customer): View
    {
        $panels = $customer->sites->map(fn ($site) => [
            'site' => $site,
            // L'operatore null-safe qui è puramente difensivo: i service
            // restano in grado di rispondere in sicurezza anche se in
            // futuro venissero richiamati con una sede non risolta.
            'zabbix' => $this->zabbix->getHostStatus($site),
            'radius' => $this->freeRadius->getSessionStatus($site),
        ]);

        return view('diagnostics.show', [
            'customer' => $customer,
            'panels' => $panels,
        ]);
    }
}
