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
use App\Support\Sequences\SequenceCode;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class QuoteController extends Controller
{
    public function index(Customer $customer, PlaceholderRenderer $renderer, SequenceGenerator $sequences): View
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
                ->with(['template', 'latestVersion', 'versions.generatedBy', 'versions.folderItem', 'generatedDocuments'])
                ->latest()->get(),
            'templates' => $templates,
            'templateFields' => $templateFields,
            'nextNumber' => $sequences->preview('quote'),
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
                $request->validated('number'),
                $request->validated('lines', []),
            ));
        } catch (MissingPlaceholderDataException|InvalidArgumentException $e) {
            return back()->withErrors(['quote' => $e->getMessage()])->withInput();
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['number' => SequenceCode::messages('number')['number.unique']])->withInput();
        }

        return redirect()->route('quotes.index', $customer)
            ->with('status', "Documento generato ({$version->parameters['document_number']}, {$version->document->title}).");
    }

    public function convert(Request $request, Customer $customer, Document $quote, QuoteGeneratorService $generator): RedirectResponse
    {
        abort_unless($quote->customer_id === $customer->id && $quote->type === 'quote', 404);

        try {
            $order = $generator->convertToOrder($quote, $request->user());
        } catch (MissingPlaceholderDataException|InvalidArgumentException $e) {
            return back()->withErrors(['quote' => $e->getMessage()]);
        }

        return back()->with('status', "Ordine {$order->number} creato dal preventivo {$quote->number}.");
    }

    public function updateNumber(Request $request, Customer $customer, Document $quote, QuoteGeneratorService $generator): RedirectResponse
    {
        abort_unless($quote->customer_id === $customer->id && $quote->type === 'quote', 404);

        $number = $request->validate(
            ['number' => ['required', ...SequenceCode::rules(Document::class, 'number', $quote)]],
            SequenceCode::messages('number'),
        )['number'];

        if ($number === $quote->number) {
            return back();
        }

        try {
            $generator->renumber($quote, $number, $request->user());
        } catch (MissingPlaceholderDataException|InvalidArgumentException $e) {
            return back()->withErrors(['number' => $e->getMessage()]);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['number' => SequenceCode::messages('number')['number.unique']]);
        }

        return back()->with('status', "Il preventivo ora è {$number}. Il PDF è stato rigenerato.");
    }
}
