<?php

namespace App\Http\Controllers;

use App\Models\Document;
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
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        $documents = $query->latest()->paginate(20)->withQueryString();

        $kpis = Document::query()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return view('documents.archive', [
            'documents' => $documents,
            'kpis' => $kpis,
            'unassignedCount' => Document::query()->whereNull('customer_id')->count(),
            'typeLabels' => self::TYPE_LABELS,
            'filters' => $request->only('q', 'type'),
        ]);
    }
}
