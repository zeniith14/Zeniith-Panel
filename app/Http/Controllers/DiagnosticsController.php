<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\FreeRadiusService;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class DiagnosticsController extends Controller
{
    public function __construct(
        private readonly FreeRadiusService $freeRadius,
    ) {}

    /**
     * Sessione RADIUS di ogni sede del cliente. Il service è null-safe e non
     * lancia eccezioni: una sede senza parametri risulta "non configurata".
     */
    public function show(Customer $customer): View
    {
        abort_unless(Route::has('network-status.index'), 404);

        $panels = $customer->sites->map(fn ($site) => [
            'site' => $site,
            'radius' => $this->freeRadius->getSessionStatus($site),
        ]);

        return view('diagnostics.show', [
            'customer' => $customer,
            'panels' => $panels,
        ]);
    }
}
