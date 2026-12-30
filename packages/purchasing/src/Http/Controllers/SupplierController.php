<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Purchasing\Models\Supplier;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));

        return view('purchasing::suppliers', [
            'suppliers' => Supplier::query()->withCount('orders')
                ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%"))
                ->orderBy('name')->paginate(25)->withQueryString(),
            'search' => $search,
            'editing' => $request->user()->can('purchases.edit') && $request->filled('edit') ? Supplier::query()->findOrFail($request->integer('edit')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Supplier::query()->create($this->validated($request));

        return to_route('purchasing.suppliers.index')->with('status', 'Fornitore creato.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return to_route('purchasing.suppliers.index')->with('status', 'Fornitore salvato.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($supplier->orders()->exists()) {
            return back()->withErrors(['supplier' => 'Ha degli ordini: disattivalo invece di eliminarlo.']);
        }

        $supplier->delete();

        return to_route('purchasing.suppliers.index')->with('status', 'Fornitore eliminato.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return [...$request->validate([
            'name' => ['required', 'string', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]), 'is_active' => $request->boolean('is_active')];
    }
}
