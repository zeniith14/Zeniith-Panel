<?php

namespace Modules\Quality\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Quality\Models\Check;
use Modules\Quality\Models\Point;

class QualityController extends Controller
{
    public function index(Request $request): View
    {
        $all = $request->boolean('all');

        return view('quality::index', [
            'checks' => Check::query()->with('point')->when(! $all, fn ($query) => $query->where(fn ($open) => $open->whereNull('result')->orWhere('result', 'fail')))->latest()->orderByDesc('id')->paginate(30)->withQueryString(),
            'points' => Point::query()->orderBy('name')->get(),
            'items' => CatalogItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'all' => $all,
        ]);
    }

    /** Un controllo fallito si può rifare dopo la correzione; uno superato resta. */
    public function record(Request $request, Check $qualityCheck): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(['pass', 'fail'])],
            'note' => ['nullable', 'required_if:result,fail', 'string', 'max:1000'],
        ], ['note.required_if' => 'Scrivi cosa non va.']);
        abort_if($qualityCheck->result === 'pass', 422, 'Il controllo è già superato.');
        $qualityCheck->update($data + ['checked_by_id' => $request->user()->id, 'checked_at' => now()]);

        return back()->with('status', 'Controllo registrato.');
    }

    public function point(Request $request, ?Point $qualityPoint = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'catalog_item_id' => ['nullable', 'exists:catalog_items,id'],
            'instructions' => ['nullable', 'string', 'max:5000'],
        ]) + ['is_active' => $request->boolean('is_active')];
        $qualityPoint?->exists ? $qualityPoint->update($data) : Point::query()->create($data);

        return back()->with('status', 'Punto di controllo salvato.');
    }
}
