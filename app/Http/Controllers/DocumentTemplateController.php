<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentTemplateRequest;
use App\Models\ContractSection;
use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DocumentTemplateController extends Controller
{
    public function index(): View
    {
        return view('document-templates.index', [
            'templates' => DocumentTemplate::query()->with('sections')->orderBy('name')->get(),
            'placeholders' => DocumentPlaceholder::query()->where('is_active', true)->orderBy('category')->orderBy('key')->get()->groupBy(fn (DocumentPlaceholder $p) => $p->category->label()),
            'sections' => ContractSection::query()->where('is_active', true)->orderBy('title')->get(),
        ]);
    }

    public function store(StoreDocumentTemplateRequest $request): RedirectResponse
    {
        $template = DocumentTemplate::create([
            ...$request->safe()->except(['is_active', 'sections']),
            'is_active' => $request->boolean('is_active', true),
            'created_by_id' => $request->user()->id,
            'updated_by_id' => $request->user()->id,
        ]);

        $this->syncSections($template, $request->sectionSlugs());

        return redirect()->route('document-templates.index')->with('status', 'Template creato.');
    }

    public function update(StoreDocumentTemplateRequest $request, DocumentTemplate $template): RedirectResponse
    {
        $template->update([
            ...$request->safe()->except(['is_active', 'sections']),
            'is_active' => $request->boolean('is_active'),
            'updated_by_id' => $request->user()->id,
        ]);

        $this->syncSections($template, $request->sectionSlugs());

        return redirect()->route('document-templates.index')->with('status', 'Template aggiornato.');
    }

    /**
     * @param  list<string>  $slugs  ordinati come voluti nel documento finale
     */
    private function syncSections(DocumentTemplate $template, array $slugs): void
    {
        $sections = ContractSection::query()->whereIn('slug', $slugs)->get()->keyBy('slug');

        $sync = [];
        foreach (array_values($slugs) as $order => $slug) {
            if ($sections->has($slug)) {
                $sync[$sections[$slug]->id] = ['sort_order' => $order];
            }
        }

        $template->sections()->sync($sync);
    }
}
