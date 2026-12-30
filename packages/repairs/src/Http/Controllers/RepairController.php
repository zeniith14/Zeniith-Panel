<?php

namespace Modules\Repairs\Http\Controllers;

use App\Contracts\InvoiceDrafter;
use App\Contracts\StockIssuer;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Repairs\Models\Repair;
use Modules\Repairs\Support\Workshop;

class RepairController extends Controller
{
    public function __construct(private readonly Workshop $workshop) {}

    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), Repair::STATUSES) ? (string) $request->query('status') : null;
        $search = trim((string) $request->query('search'));

        return view('repairs::index', [
            'repairs' => Repair::query()->with('customer:id,name')
                ->when($status, fn ($query) => $query->where('status', $status), fn ($query) => $query->whereNotIn('status', ['done', 'cancelled']))
                ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match->whereLike('number', "%{$search}%")->orWhereLike('serial', "%{$search}%")->orWhereLike('device', "%{$search}%")))
                ->latest()->orderByDesc('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'search' => $search,
            'customers' => $request->user()->can('repairs.manage') ? Customer::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(Repair $repair): View
    {
        $drafter = app()->bound(InvoiceDrafter::class) ? app(InvoiceDrafter::class) : null;

        return view('repairs::show', [
            'repair' => $repair->load(['customer:id,name', 'parts']),
            'items' => CatalogItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'taxRates' => TaxRate::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'warehouses' => app()->bound(StockIssuer::class) ? app(StockIssuer::class)->warehouses() : [],
            'canDraft' => $drafter !== null,
            'invoiceLabel' => $repair->invoice_id !== null ? $drafter?->label($repair->invoice_id) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $repair = $this->workshop->open($this->validated($request) + $request->validate(['customer_id' => ['required', 'exists:customers,id']]));

        return redirect()->route('repairs.show', $repair)->with('status', "Riparazione {$repair->number} aperta.");
    }

    public function update(Request $request, Repair $repair): RedirectResponse
    {
        abort_unless($repair->isOpen(), 422, 'La riparazione è chiusa.');
        $repair->update($this->validated($request));

        return back()->with('status', 'Scheda salvata.');
    }

    public function addPart(Request $request, Repair $repair): RedirectResponse
    {
        abort_unless($repair->isOpen(), 422, 'La riparazione è chiusa.');
        $data = $request->validate([
            'catalog_item_id' => ['nullable', 'exists:catalog_items,id'],
            'description' => ['nullable', 'required_without:catalog_item_id', 'string', 'max:255'],
            'quantity' => ['required', 'decimal:0,4', 'gt:0', 'max:100000'],
            'unit_price' => ['nullable', 'decimal:0,8', 'min:0', 'max:1000000'],
            'tax_rate_id' => ['nullable', 'exists:tax_rates,id'],
        ]);
        // Quello che resta vuoto viene dal catalogo, poi dall'aliquota predefinita.
        $item = isset($data['catalog_item_id']) ? CatalogItem::query()->find($data['catalog_item_id']) : null;
        $taxRateId = $data['tax_rate_id'] ?? $item?->tax_rate_id ?? TaxRate::query()->where('is_default', true)->value('id');
        if ($taxRateId === null) {
            return back()->withErrors(['tax_rate_id' => 'Scegli l’aliquota IVA.']);
        }
        $repair->parts()->create([
            'catalog_item_id' => $item?->id,
            'description' => $data['description'] ?? $item->name,
            'quantity' => $data['quantity'],
            'unit_price' => $data['unit_price'] ?? $item?->base_price ?? 0,
            'tax_rate_id' => $taxRateId,
        ]);

        return back()->with('status', 'Riga aggiunta.');
    }

    public function removePart(Repair $repair, int $part): RedirectResponse
    {
        abort_unless($repair->isOpen(), 422, 'La riparazione è chiusa.');
        $repair->parts()->findOrFail($part)->delete();

        return back()->with('status', 'Riga tolta.');
    }

    public function move(Request $request, Repair $repair): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Repair::STATUSES))], 'warehouse_id' => ['nullable', 'integer']]);

        try {
            $this->workshop->move($repair, $data['status'], isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with('status', 'Stato aggiornato.');
    }

    public function invoice(Repair $repair): RedirectResponse
    {
        try {
            $this->workshop->invoice($repair);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['invoice' => $exception->getMessage()]);
        }

        return back()->with('status', 'Bozza di fattura creata.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'device' => ['required', 'string', 'max:200'],
            'serial' => ['nullable', 'string', 'max:100'],
            'problem' => ['required', 'string', 'max:5000'],
            'work_done' => ['nullable', 'string', 'max:5000'],
            'technician_id' => ['nullable', 'exists:users,id'],
        ]) + ['under_warranty' => $request->boolean('under_warranty')];
    }
}
