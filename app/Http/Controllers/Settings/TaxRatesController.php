<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaxRateRequest;
use App\Models\TaxRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Impostazioni > Aliquote IVA. Non si eliminano: si disattivano. */
class TaxRatesController extends Controller
{
    public function index(): View
    {
        return view('settings.tax-rates.index', ['taxRates' => TaxRate::query()->orderByDesc('is_active')->orderByDesc('rate')->orderBy('id')->get()]);
    }

    public function store(TaxRateRequest $request): RedirectResponse
    {
        $this->save(new TaxRate, $request);

        return to_route('settings.tax-rates.index')->with('status', 'Aliquota aggiunta.');
    }

    public function update(TaxRateRequest $request, TaxRate $taxRate): RedirectResponse
    {
        $this->save($taxRate, $request);

        return to_route('settings.tax-rates.index')->with('status', 'Aliquota salvata. I documenti già creati non cambiano.');
    }

    private function save(TaxRate $taxRate, TaxRateRequest $request): void
    {
        DB::transaction(function () use ($taxRate, $request): void {
            $isDefault = $request->boolean('is_default') && $request->boolean('is_active');

            if ($isDefault) {
                TaxRate::query()->whereKeyNot($taxRate->id ?? 0)->update(['is_default' => false]);
            }

            $taxRate->fill([...$request->validated(), 'natura' => $request->validated('natura'), 'is_default' => $isDefault, 'is_active' => $request->boolean('is_active')])->save();
        });
    }
}
