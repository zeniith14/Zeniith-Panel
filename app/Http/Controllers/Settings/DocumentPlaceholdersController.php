<?php

namespace App\Http\Controllers\Settings;

use App\Enums\PlaceholderCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDocumentPlaceholderRequest;
use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;
use App\Services\Documents\PlaceholderRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DocumentPlaceholdersController extends Controller
{
    public function index(PlaceholderRenderer $renderer): View
    {
        $placeholders = DocumentPlaceholder::query()->orderBy('category')->orderBy('key')->get();

        // Un template che usa la chiave: aiuta a capire se un placeholder è
        // ancora in uso prima di disattivarlo o toccare la sua formula.
        $templates = DocumentTemplate::query()->get(['id', 'name', 'body']);
        $usedBy = $placeholders->mapWithKeys(function (DocumentPlaceholder $placeholder) use ($templates, $renderer) {
            $names = $templates->filter(fn (DocumentTemplate $t) => in_array($placeholder->key, $renderer->tagsIn($t->body), true))->pluck('name');

            return [$placeholder->key => $names];
        });

        return view('settings.document-placeholders.index', [
            'placeholders' => $placeholders->groupBy(fn (DocumentPlaceholder $p) => $p->category->label()),
            'categories' => PlaceholderCategory::cases(),
            'usedBy' => $usedBy,
        ]);
    }

    public function store(StoreDocumentPlaceholderRequest $request): RedirectResponse
    {
        DocumentPlaceholder::create([
            ...$request->safe()->except(['is_required', 'is_manual', 'is_active']),
            'is_required' => $request->boolean('is_required'),
            'is_manual' => $request->boolean('is_manual'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('settings.document-placeholders.index')->with('status', 'Placeholder creato.');
    }

    public function update(StoreDocumentPlaceholderRequest $request, DocumentPlaceholder $placeholder): RedirectResponse
    {
        $placeholder->update([
            ...$request->safe()->except(['is_required', 'is_manual', 'is_active']),
            'is_required' => $request->boolean('is_required'),
            'is_manual' => $request->boolean('is_manual'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('settings.document-placeholders.index')->with('status', 'Placeholder aggiornato.');
    }

    public function destroy(DocumentPlaceholder $placeholder, PlaceholderRenderer $renderer): RedirectResponse
    {
        $inUse = DocumentTemplate::query()->get(['id', 'body'])
            ->contains(fn (DocumentTemplate $t) => in_array($placeholder->key, $renderer->tagsIn($t->body), true));

        abort_if($inUse, 409, 'Il placeholder è usato in almeno un template: rimuovilo prima da lì.');

        $placeholder->delete();

        return redirect()->route('settings.document-placeholders.index')->with('status', 'Placeholder eliminato.');
    }
}
