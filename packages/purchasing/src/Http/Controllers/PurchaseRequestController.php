<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\PurchaseRequest;
use Modules\Purchasing\Models\Supplier;
use Modules\Purchasing\Support\Purchases;

class PurchaseRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $approves = $user->can('purchases.edit');

        return view('purchasing::requests', [
            'approves' => $approves,
            // Chi chiede vede le proprie, chi approva tutte; in attesa per prime.
            'requests' => PurchaseRequest::query()->with(['requester:id,name', 'order:id,number'])
                ->when(! $approves, fn ($query) => $query->where('requested_by_id', $user->id))
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->paginate(30),
            'items' => CatalogItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name']),
            'suppliers' => $approves ? Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'catalog_item_id' => ['nullable', Rule::exists('catalog_items', 'id')],
            'description' => ['nullable', 'required_without:catalog_item_id', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'description.required_without' => 'Scegli una voce del catalogo o descrivi cosa serve.',
            'quantity.*' => 'La quantità deve essere maggiore di zero.',
        ]);
        $data['description'] = filled($data['description'] ?? null) ? $data['description'] : CatalogItem::query()->findOrFail($data['catalog_item_id'])->name;

        PurchaseRequest::query()->create([...$data, 'requested_by_id' => $request->user()->id]);

        return back()->with('status', 'Richiesta inviata.');
    }

    /** Le richieste scelte diventano la bozza di un ordine a quel fornitore, oppure si rifiutano. */
    public function decide(Request $request, Purchases $purchases): RedirectResponse
    {
        $data = $request->validate([
            'requests' => ['required', 'array', 'min:1', 'max:100'],
            'requests.*' => ['integer'],
            'decision' => ['required', 'in:approve,reject'],
            'supplier_id' => ['nullable', 'required_if:decision,approve', Rule::exists('suppliers', 'id')],
            'decision_note' => ['nullable', 'string', 'max:500'],
        ], ['requests.required' => 'Scegli almeno una richiesta.', 'supplier_id.required_if' => 'Scegli il fornitore.']);

        $order = DB::transaction(function () use ($data, $purchases, $request) {
            $pending = PurchaseRequest::query()->whereKey($data['requests'])->where('status', 'pending')->lockForUpdate()->get();
            if ($pending->isEmpty()) {
                return false;
            }

            $order = $data['decision'] === 'reject' ? null : $purchases->save(new PurchaseOrder, [
                'supplier_id' => $data['supplier_id'],
                'lines' => $pending->map(fn (PurchaseRequest $row): array => [
                    'catalog_item_id' => $row->catalog_item_id, 'description' => $row->description, 'quantity' => (string) $row->quantity,
                ])->all(),
            ], $request->user());

            PurchaseRequest::query()->whereKey($pending->modelKeys())->update([
                'status' => $order === null ? 'rejected' : 'approved',
                'purchase_order_id' => $order?->id,
                'decided_by_id' => $request->user()->id,
                'decision_note' => $data['decision_note'] ?? null,
            ]);

            return $order;
        }, 3);

        if ($order === false) {
            return back()->withErrors(['requests' => 'Quelle richieste sono già state decise.']);
        }

        return $order === null
            ? back()->with('status', 'Richieste rifiutate.')
            : to_route('purchasing.orders.show', $order)->with('status', 'Bozza di ordine creata dalle richieste: controlla prezzi e quantità.');
    }
}
