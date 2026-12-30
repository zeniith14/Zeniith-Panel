<?php

namespace Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Billing\Http\Requests\UpdateBillingSettingsRequest;
use Modules\Billing\Models\BillingSetting;

class BillingSettingsController extends Controller
{
    public function edit(): View
    {
        return view('billing::settings.edit', [
            'settings' => BillingSetting::current(),
            'taxRegimes' => BillingSetting::TAX_REGIMES,
            'paymentMethods' => BillingSetting::PAYMENT_METHODS,
        ]);
    }

    public function update(UpdateBillingSettingsRequest $request): RedirectResponse
    {
        $settings = BillingSetting::query()->first() ?? new BillingSetting;
        $settings->fill($request->validated());
        $settings->save();

        return redirect()->route('billing.settings.edit')->with('status', 'Dati fiscali azienda salvati.');
    }
}
