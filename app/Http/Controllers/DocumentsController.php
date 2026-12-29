<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\DocumentTag;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentsController extends Controller
{
    private const TYPE_LABELS = [
        'contract' => 'Contratto',
        'quote' => 'Preventivo',
        'purchase_order' => 'Ordine di acquisto',
        'network_diagram' => 'Schema funzionale',
        'intervention_report' => 'Rapporto intervento',
        'invoice' => 'Fattura',
        'other' => 'Altro',
    ];

    public function index(Request $request): View
    {
        $query = Document::query()->with(['customer', 'latestVersion.generatedBy']);

        if ($request->filled('q')) {
            $search = $request->string('q')->toString();
            $query->where(function ($inner) use ($search) {
                $inner->where('title', 'like', "%{$search}%")
                    ->orWhere('number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }

        if ($request->filled('folder_id')) {
            $query->where('document_folder_id', $request->integer('folder_id'));
        }

        if ($request->filled('tag')) {
            $query->whereHas('tags', fn ($tags) => $tags->where('name', $request->string('tag')->toString()));
        }

        $documents = $query->with('tags')->latest()->paginate(20)->withQueryString();

        $kpis = Document::query()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return view('documents.archive', [
            'documents' => $documents,
            'kpis' => $kpis,
            'unassignedCount' => Document::query()->whereNull('customer_id')->count(),
            'typeLabels' => self::TYPE_LABELS,
            'filters' => $request->only('q', 'type', 'customer_id', 'folder_id', 'tag'),
            'folders' => DocumentFolder::paths(),
            'tags' => DocumentTag::query()->orderBy('name')->pluck('name'),
            'filterCustomer' => $request->filled('customer_id') ? Customer::query()->find($request->integer('customer_id'), ['id', 'name']) : null,
        ]);
    }
}
