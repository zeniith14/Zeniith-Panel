<?php

namespace Modules\Pos\Http\Controllers;

use App\Contracts\StockIssuer;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Pos\Models\Register;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\Session;
use Modules\Pos\Support\Till;

class PosController extends Controller
{
    public function __construct(private readonly Till $till) {}

    public function index(Request $request): View
    {
        return view('pos::index', [
            'registers' => Register::query()->orderByDesc('is_active')->orderBy('name')->get(),
            'open' => Session::query()->whereNull('closed_at')->get()->keyBy('register_id'),
            'closed' => Session::query()->with('register:id,name')->whereNotNull('closed_at')
                ->when(! $request->user()->can('pos.manage'), fn ($query) => $query->where('opened_by_id', $request->user()->id))
                ->latest('closed_at')->limit(30)->get(),
            'warehouses' => app()->bound(StockIssuer::class) ? app(StockIssuer::class)->warehouses() : [],
        ]);
    }

    public function register(Request $request, ?Register $posRegister = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'warehouse_id' => ['nullable', 'integer', Rule::in(app()->bound(StockIssuer::class) ? array_keys(app(StockIssuer::class)->warehouses()) : [])],
        ]) + ['has_tables' => $request->boolean('has_tables'), 'is_active' => $request->boolean('is_active')];
        $posRegister?->exists ? $posRegister->update($data) : Register::query()->create($data);

        return back()->with('status', 'Cassa salvata.');
    }

    public function open(Request $request, Register $posRegister): RedirectResponse
    {
        $data = $request->validate(['opening_cash' => ['required', 'decimal:0,2', 'min:0', 'max:1000000']]);
        abort_unless($posRegister->is_active, 422, 'La cassa non è in uso.');
        $session = DB::transaction(function () use ($posRegister, $data, $request): Session {
            Register::query()->lockForUpdate()->findOrFail($posRegister->id);

            return $posRegister->openSession() ?? Session::query()->create($data + ['register_id' => $posRegister->id, 'opened_by_id' => $request->user()->id]);
        });

        return redirect()->route('pos.sell', $session->id);
    }

    public function sell(Request $request, Session $posSession): View
    {
        $table = mb_substr(trim((string) $request->query('table')), 0, 50) ?: null;
        $open = $posSession->sales()->where('status', 'open')->get();

        return view('pos::sell', [
            'session' => $posSession->load('register'),
            'products' => CatalogItem::query()->with('taxRate')->where('is_active', true)->orderBy('name')->limit(500)->get()
                ->map(fn (CatalogItem $item): array => ['id' => $item->id, 'name' => $item->name, 'code' => (string) ($item->barcode ?: $item->sku), 'price' => (float) $this->till->priceOf($item)])->values(),
            'table' => $table,
            'parked' => $open,
            'current' => $table === null ? [] : collect($open->firstWhere('table_name', $table)?->lines ?? [])
                ->map(fn (array $line): array => ['id' => $line['catalog_item_id'], 'name' => $line['description'], 'price' => (float) $line['price'], 'quantity' => (float) $line['quantity']])->all(),
            'last' => $posSession->sales()->where('status', 'paid')->latest('paid_at')->orderByDesc('id')->limit(10)->get(),
            'expected' => $this->till->expectedCash($posSession),
        ]);
    }

    public function sale(Request $request, Session $posSession): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['park', 'pay'])],
            'table' => ['nullable', 'required_if:action,park', 'string', 'max:50'],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.catalog_item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:10000'],
            'payment' => ['nullable', 'required_if:action,pay', Rule::in(array_keys(Sale::PAYMENTS))],
            'received' => ['nullable', 'decimal:0,2', 'min:0', 'max:1000000'],
        ], ['lines.required' => 'Il conto è vuoto.', 'table.required_if' => 'Indica il tavolo.']);

        try {
            if ($data['action'] === 'park') {
                $this->till->park($posSession, $data['table'], array_values($data['lines']), $request->user());

                return redirect()->route('pos.sell', $posSession->id)->with('status', "Conto del tavolo {$data['table']} salvato.");
            }
            $sale = $this->till->pay($posSession, $data['table'] ?? null, array_values($data['lines']), $data['payment'], $data['received'] ?? null, $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()]);
        }

        return redirect()->route('pos.receipt', $sale->id);
    }

    public function receipt(Sale $posSale): View
    {
        abort_unless($posSale->status === 'paid', 404);

        return view('pos::receipt', ['sale' => $posSale->load('session.register')]);
    }

    public function close(Request $request, Session $posSession): RedirectResponse
    {
        $data = $request->validate(['counted_cash' => ['required', 'decimal:0,2', 'min:0', 'max:1000000']]);
        try {
            $this->till->close($posSession, $data['counted_cash']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['counted_cash' => $exception->getMessage()]);
        }

        return redirect()->route('pos.index')->with('status', 'Cassa chiusa.');
    }
}
