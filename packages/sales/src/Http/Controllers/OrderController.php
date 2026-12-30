<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\CompanyProfile;
use App\Contracts\InvoiceDrafter;
use App\Contracts\StockIssuer;
use App\Http\Controllers\Controller;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Visibility\RecordVisibility;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Sales\Models\Delivery;
use Modules\Sales\Models\OrderInvoice;
use Modules\Sales\Support\Orders;

/** Elenco ordini, avanzamento, consegne e fatture. */
class OrderController extends Controller
{
    public const STATUSES = ['to_deliver' => 'Da consegnare', 'to_invoice' => 'Da fatturare', 'done' => 'Completati'];

    public function __construct(private readonly Orders $orders, private readonly RecordVisibility $visibility) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'owner' => ['nullable', 'integer'],
        ]);
        $this->orders->forgetDeletedInvoices();

        $query = $this->orders->visibleTo($user)->with(['customer:id,name', 'versions.generatedBy:id,name'])->latest('id');

        if (filled($filters['search'] ?? null)) {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn (Builder $inner) => $inner->whereRaw('lower(number) like ?', [$term])
                ->orWhereHas('customer', fn (Builder $customer) => $customer->whereRaw('lower(name) like ?', [$term])));
        }
        if (filled($filters['owner'] ?? null)) {
            $query->whereHas('versions', fn (Builder $version) => $version->where('version_number', 1)->where('generated_by_id', $filters['owner']));
        }
        if (filled($filters['status'] ?? null)) {
            $this->orders->whereStatus($query, $filters['status']);
        }

        $orders = $query->paginate(25)->withQueryString();
        $ids = $this->visibility->userIds($user, 'sales_orders');

        return view('sales::orders.index', [
            'orders' => $orders,
            'progress' => $orders->getCollection()->mapWithKeys(fn (Document $order): array => [$order->id => $this->orders->progress($order)]),
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'owners' => User::query()->when($ids !== null, fn (Builder $q) => $q->whereKey($ids))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, int $order): View
    {
        $order = $this->find($request, $order);
        $this->orders->forgetDeletedInvoices($order->id);
        $drafter = app()->bound(InvoiceDrafter::class) ? app(InvoiceDrafter::class) : null;

        return view('sales::orders.show', [
            'order' => $order->load(['customer', 'latestVersion']),
            'rows' => $this->orders->progress($order),
            'deliveries' => Delivery::query()->where('document_id', $order->id)->with(['lines.documentLine', 'author:id,name'])->latest('id')->get(),
            'invoices' => OrderInvoice::query()->where('document_id', $order->id)->oldest('id')->get()
                ->map(fn (OrderInvoice $link): ?string => $drafter?->label($link->invoice_id))->filter(),
            'canInvoice' => $drafter !== null && $request->user()->can('sales_orders.invoice'),
            'warehouses' => app()->bound(StockIssuer::class) ? app(StockIssuer::class)->warehouses() : [],
            'today' => LocalDate::today(),
        ]);
    }

    public function deliver(Request $request, int $order): RedirectResponse
    {
        $order = $this->find($request, $order);
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'delivered_on' => ['required', 'date_format:Y-m-d'],
            'warehouse_id' => ['nullable', 'integer', Rule::in(app()->bound(StockIssuer::class) ? array_keys(app(StockIssuer::class)->warehouses()) : [])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $delivery = $this->orders->deliver($order, $data['quantities'], $data['delivered_on'],
                isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, $data['notes'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()])->withInput();
        }

        return redirect()->route('sales.orders.show', $order->id)->with('status', "Consegna {$delivery->number} registrata.");
    }

    public function invoice(Request $request, int $order): RedirectResponse
    {
        $order = $this->find($request, $order);
        $basis = $request->validate(['basis' => ['required', 'in:ordered,delivered']])['basis'];

        try {
            $this->orders->invoice($order, $basis);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('sales.orders.show', $order->id)->with('status', 'Bozza di fattura creata: la trovi in Fatturazione.');
    }

    public function deposit(Request $request, int $order): RedirectResponse
    {
        $order = $this->find($request, $order);
        $percent = (string) $request->validate(['percent' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100']])['percent'];

        try {
            $this->orders->invoiceDeposit($order, $percent);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('sales.orders.show', $order->id)->with('status', 'Bozza di fattura di acconto creata: la trovi in Fatturazione.');
    }

    /** Il documento di trasporto di una consegna, da stampare e far firmare. */
    public function deliveryNote(Request $request, int $order, int $delivery, CompanyProfile $company): Response
    {
        $order = $this->find($request, $order)->load('customer');
        $delivery = Delivery::query()->where('document_id', $order->id)->with('lines.documentLine')->findOrFail($delivery);

        return Pdf::loadView('sales::orders.delivery-note', [
            'company' => $company,
            'order' => $order,
            'delivery' => $delivery,
            'site' => $order->customer_site_id !== null
                ? CustomerSite::query()->find($order->customer_site_id)
                : $order->customer->sites()->oldest('id')->first(),
        ])->stream("{$delivery->number}.pdf");
    }

    /** Un ordine che non si può vedere risponde 404. */
    private function find(Request $request, int $id): Document
    {
        return $this->orders->visibleTo($request->user())->findOrFail($id);
    }
}
