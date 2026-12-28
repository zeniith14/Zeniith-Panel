<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateQuoteRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;
use App\Services\Documents\MissingPlaceholderDataException;
use App\Services\Documents\PlaceholderRenderer;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\QuoteGenerationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use InvalidArgumentException;

class QuoteController extends Controller
{
    public function index(Customer $customer, PlaceholderRenderer $renderer): View
    {
        $templates = DocumentTemplate::query()->where('is_active', true)->with('sections')->orderBy('name')->get();
        $manualPlaceholders = DocumentPlaceholder::query()->where('is_manual', true)->where('is_active', true)->get();

        // Per ogni template, solo i placeholder manual che il template usa
        // davvero (corpo + sezioni composte): il form di generazione mostra
        // esattamente i campi di quella sottocategoria, non l'intero catalogo.
        $templateFields = $templates->mapWithKeys(function (DocumentTemplate $template) use ($renderer, $manualPlaceholders) {
            $tags = $renderer->tagsIn($template->fullBody());
            $fields = $manualPlaceholders->whereIn('key', $tags)->map(fn (DocumentPlaceholder $p) => [
                'key' => $p->key,
                'label' => $p->label,
                'required' => $p->is_required,
            ])->values();

            return [$template->id => $fields];
        });

        return view('quotes.index', [
            'customer' => $customer,
            'documents' => Document::query()->where('customer_id', $customer->id)->whereIn('type', ['quote', 'purchase_order'])
                ->with(['template', 'versions.generatedBy', 'versions.folderItem'])
                ->latest()->get(),
            'templates' => $templates,
            'templateFields' => $templateFields,
            'sites' => $customer->sites()->orderBy('name')->get(),
        ]);
    }

    public function store(GenerateQuoteRequest $request, Customer $customer, QuoteGeneratorService $generator): RedirectResponse
    {
        try {
            $version = $generator->generate(new QuoteGenerationRequest(
                DocumentTemplate::query()->findOrFail($request->integer('document_template_id')),
                CustomerSite::query()->findOrFail($request->integer('customer_site_id')),
                $request->user(),
                (array) $request->input('manual', []),
                $request->string('document_type', 'quote')->toString(),
            ));
        } catch (MissingPlaceholderDataException|InvalidArgumentException $e) {
            return back()->withErrors(['quote' => $e->getMessage()])->withInput();
        }

        return redirect()->route('quotes.index', $customer)
            ->with('status', "Documento generato ({$version->document->title}).");
    }
}
