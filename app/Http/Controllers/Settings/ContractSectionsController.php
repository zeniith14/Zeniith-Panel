<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContractSectionRequest;
use App\Models\ContractSection;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ContractSectionsController extends Controller
{
    public function index(): View
    {
        return view('settings.contract-sections.index', [
            'sections' => ContractSection::query()->orderBy('sort_order')->orderBy('title')->get(),
        ]);
    }

    public function store(StoreContractSectionRequest $request): RedirectResponse
    {
        ContractSection::create([
            ...$request->safe()->except('is_active'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('settings.contract-sections.index')->with('status', 'Sezione creata.');
    }

    public function update(StoreContractSectionRequest $request, ContractSection $section): RedirectResponse
    {
        $section->update([
            ...$request->safe()->except('is_active'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('settings.contract-sections.index')->with('status', 'Sezione aggiornata.');
    }

    public function destroy(ContractSection $section): RedirectResponse
    {
        abort_if($section->templates()->exists(), 409, 'La sezione è usata in almeno un template: rimuovila prima dai template.');

        $section->delete();

        return redirect()->route('settings.contract-sections.index')->with('status', 'Sezione eliminata.');
    }
}
