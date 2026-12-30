<?php

namespace Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Purchasing\Models\PurchaseRequest;
use Modules\Purchasing\Support\ReorderProposal;

class ReorderController extends Controller
{
    public function index(ReorderProposal $proposal): View
    {
        return view('purchasing::reorder', ['rows' => $proposal->rows()]);
    }

    /** Le voci scelte diventano richieste di acquisto; la quantità si ricalcola qui. */
    public function store(Request $request, ReorderProposal $proposal): RedirectResponse
    {
        $data = $request->validate(
            ['items' => ['required', 'array', 'min:1'], 'items.*' => ['integer']],
            ['items.required' => 'Scegli almeno una voce.'],
        );

        $created = DB::transaction(function () use ($data, $proposal, $request): int {
            $rows = array_intersect_key($proposal->rows(), array_flip($data['items']));
            foreach ($rows as $id => $row) {
                PurchaseRequest::query()->create([
                    'catalog_item_id' => $id,
                    'description' => $row['item']->name,
                    'quantity' => $row['quantity'],
                    'reason' => 'Riordino: scorta sotto la minima',
                    'requested_by_id' => $request->user()->id,
                ]);
            }

            return count($rows);
        });

        return to_route('purchasing.requests.index')->with('status', $created === 0 ? 'Niente da riordinare.' : "Richieste create: {$created}.");
    }
}
