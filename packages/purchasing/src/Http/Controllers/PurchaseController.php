<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Contracts\CompanyProfile;
use App\Contracts\StockIssuer;
use App\Contracts\StockReceiver;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Support\LocalDate;
use App\Support\Sales\LineRules;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Purchasing\Mail\PurchaseOrderMail;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\Supplier;
use Modules\Purchasing\Support\Purchases;

class PurchaseController extends Controller
{
    public function __construct(private readonly Purchases $purchases) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(PurchaseOrder::STATUSES))],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        return view('purchasing::index', [
            'orders' => PurchaseOrder::query()->with(['supplier:id,name', 'lines.receiptLines'])
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['supplier_id'] ?? null, fn ($query, $id) => $query->where('supplier_id', $id))
                ->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'shortages' => $this->shortages(),
        ]);
    }

    public function create(Request $request): View
    {
        $lines = [];

        // "Riordina": una riga per ogni voce sotto la scorta minima.
        if ($request->boolean('shortages')) {
            foreach ($this->shortages() as $itemId => $missing) {
                $lines[] = ['catalog_item_id' => (string) $itemId, 'description' => '', 'quantity' => (string) (float) $missing, 'unit_price' => (string) (float) $this->purchases->lastPrice($itemId)];
            }
        }

        return $this->form(new PurchaseOrder, $lines);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new PurchaseOrder);
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $order = $purchaseOrder->load(['supplier', 'lines.receiptLines', 'receipts.lines.orderLine', 'receipts.author:id,name', 'author:id,name']);

        if ($order->status === 'draft' && request()->user()->can('purchases.edit')) {
            return $this->form($order, $order->lines->map(fn ($line): array => [
                'catalog_item_id' => (string) ($line->catalog_item_id ?? ''), 'description' => $line->description,
                'quantity' => (string) (float) $line->quantity, 'unit_price' => (string) (float) $line->unit_price,
            ])->all());
        }

        return view('purchasing::show', [
            'order' => $order,
            'warehouses' => app()->bound(StockReceiver::class) ? app(StockReceiver::class)->warehouses() : [],
            'today' => LocalDate::today(),
        ]);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        return $this->save($request, $purchaseOrder);
    }

    public function status(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $order = $purchaseOrder;
        $status = $request->validate(['status' => ['required', 'in:ordered,cancelled']])['status'];

        try {
            $this->purchases->changeStatus($order, $status);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['order' => $e->getMessage()]);
        }

        return to_route('purchasing.orders.show', $order)->with('status', $status === 'ordered' ? 'Ordine confermato.' : 'Ordine annullato.');
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $order = $purchaseOrder;
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:999999'],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'warehouse_id' => ['nullable', 'integer', Rule::in(app()->bound(StockReceiver::class) ? array_keys(app(StockReceiver::class)->warehouses()) : [])],
            'supplier_document' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $receipt = $this->purchases->receive($order, $data['quantities'], $data['received_on'],
                isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, $data['supplier_document'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()])->withInput();
        }

        return to_route('purchasing.orders.show', $order)->with('status', "Ricezione {$receipt->number} registrata.");
    }

    public function pdf(PurchaseOrder $purchaseOrder, CompanyProfile $company): Response
    {
        return $this->document($purchaseOrder, $company)->stream("{$purchaseOrder->number}.pdf");
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder, CompanyProfile $company): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255'], 'note' => ['nullable', 'string', 'max:2000']]);

        if ($purchaseOrder->status !== 'ordered') {
            return back()->withErrors(['order' => 'Si invia solo un ordine confermato.']);
        }

        Mail::to($data['to'])->send(new PurchaseOrderMail($purchaseOrder, $this->document($purchaseOrder, $company)->output(), $data['note'] ?? null));

        return back()->with('status', "Ordine inviato a {$data['to']}.");
    }

    public function returnGoods(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:999999'],
            'warehouse_id' => ['nullable', 'integer', Rule::in(app()->bound(StockIssuer::class) ? array_keys(app(StockIssuer::class)->warehouses()) : [])],
            'reason' => ['required', 'string', 'max:100'],
        ], ['reason.required' => 'Scrivi il motivo del reso.']);

        try {
            $receipt = $this->purchases->returnGoods($purchaseOrder, $data['quantities'],
                isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, $data['reason'], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()])->withInput();
        }

        return to_route('purchasing.orders.show', $purchaseOrder)->with('status', "Reso {$receipt->number} registrato.");
    }

    private function document(PurchaseOrder $order, CompanyProfile $company): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('purchasing::pdf', ['order' => $order->load(['supplier', 'lines']), 'company' => $company]);
    }

    private function save(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.catalog_item_id' => ['nullable', Rule::exists('catalog_items', 'id')],
            'lines.*.description' => ['nullable', 'required_without:lines.*.catalog_item_id', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'decimal:0,8', 'min:0', 'max:'.LineRules::MAX_PRICE],
        ], [
            'lines.required' => 'Aggiungi almeno una riga.',
            'lines.*.description.required_without' => 'Ogni riga ha una voce del catalogo o una descrizione.',
            'lines.*.quantity.*' => 'La quantità deve essere maggiore di zero.',
        ]);

        try {
            $order = $this->purchases->save($order, [...$data, 'lines' => array_values($data['lines'])], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['order' => $e->getMessage()])->withInput();
        }

        return to_route('purchasing.orders.show', $order)->with('status', 'Bozza salvata.');
    }

    /** @param  list<array<string, string>>  $lines */
    private function form(PurchaseOrder $order, array $lines): View
    {
        return view('purchasing::form', [
            'order' => $order,
            'lines' => array_values(old('lines', $lines)) ?: [['catalog_item_id' => '', 'description' => '', 'quantity' => '1', 'unit_price' => '']],
            'suppliers' => Supplier::query()->where('is_active', true)->orWhere('id', $order->supplier_id)->orderBy('name')->get(['id', 'name']),
            'items' => CatalogItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name']),
        ]);
    }

    /** @return array<int, string> */
    private function shortages(): array
    {
        return app()->bound(StockReceiver::class) ? app(StockReceiver::class)->shortages() : [];
    }
}
