<?php

namespace Modules\Rental\Http\Controllers;

use App\Contracts\InvoiceDrafter;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\TaxRate;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Rental\Models\Asset;
use Modules\Rental\Models\Rental;
use Modules\Rental\Support\Desk;

class RentalController extends Controller
{
    public function __construct(private readonly Desk $desk) {}

    public function index(Request $request): View
    {
        $closed = $request->boolean('closed');

        return view('rental::index', [
            'rentals' => Rental::query()->with(['asset:id,name', 'customer:id,name'])
                ->whereIn('status', $closed ? ['returned', 'cancelled'] : ['reserved', 'out'])
                ->orderBy('starts_on', $closed ? 'desc' : 'asc')->paginate(30)->withQueryString(),
            'assets' => Asset::query()->orderByDesc('is_active')->orderBy('name')->get(),
            'customers' => $request->user()->can('rental.manage') ? Customer::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'taxRates' => TaxRate::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']),
            'canInvoice' => app()->bound(InvoiceDrafter::class),
            'today' => LocalDate::today(),
            'closed' => $closed,
        ]);
    }

    public function asset(Request $request, ?Asset $rentalAsset = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'serial' => ['nullable', 'string', 'max:100'],
            'daily_price' => ['required', 'decimal:0,2', 'min:0', 'max:1000000'],
            'deposit' => ['nullable', 'decimal:0,2', 'min:0', 'max:1000000'],
            'tax_rate_id' => ['required', 'exists:tax_rates,id'],
        ]) + ['is_active' => $request->boolean('is_active')];
        $data['deposit'] ??= 0;
        $rentalAsset?->exists ? $rentalAsset->update($data) : Asset::query()->create($data);

        return back()->with('status', 'Bene salvato.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_id' => ['required', Rule::exists('rental_assets', 'id')->where('is_active', true)],
            'customer_id' => ['required', 'exists:customers,id'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['ends_on.after_or_equal' => 'La fine non può venire prima dell’inizio.']);

        try {
            $rental = $this->desk->reserve(Asset::query()->findOrFail($data['asset_id']), collect($data)->except('asset_id')->all());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['asset_id' => $exception->getMessage()]);
        }

        return back()->with('status', "Noleggio {$rental->number} prenotato.");
    }

    public function move(Request $request, Rental $rental): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['deliver', 'return', 'cancel'])]]);
        try {
            $this->desk->move($rental, $data['action']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('status', 'Noleggio aggiornato.');
    }

    public function invoice(Rental $rental): RedirectResponse
    {
        try {
            $this->desk->invoice($rental);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['invoice' => $exception->getMessage()]);
        }

        return back()->with('status', 'Bozza di fattura creata.');
    }
}
