<?php

namespace App\Http\Controllers;

use App\Contracts\CompanyProfile;
use App\Http\Requests\StoreInterventionReportRequest;
use App\Models\Document;
use App\Models\InterventionReport;
use App\Models\WorkOrder;
use App\Services\WorkOrderVisibilityService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InterventionReportsController extends Controller
{
    /**
     * Form dinamico compilato dal tecnico al termine dell'intervento.
     */
    public function create(WorkOrder $workOrder): View
    {
        $this->authorizeVisibility($workOrder);
        abort_if($workOrder->customer_site_id === null, 422, 'Associa un cliente al work order prima di compilare il rapporto.');

        $workOrder->load('site.customer', 'interventionReport.document', 'technician');

        return view('intervention-reports.create', [
            'workOrder' => $workOrder,
            'report' => $workOrder->interventionReport,
        ]);
    }

    /** Salva il rapporto e genera il PDF, che poi si scarica dalla stessa pagina. */
    public function store(StoreInterventionReportRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        abort_if($workOrder->customer_site_id === null, 422, 'Associa un cliente al work order prima di compilare il rapporto.');

        $validated = $request->validated();
        $details = $this->parseDetails($validated['details_json'] ?? '[]');

        $report = $this->saveReportAndCloseWorkOrder($workOrder, $validated, $details);

        $workOrder->load('site.customer', 'technician');
        $path = $this->storePdf($workOrder, $this->renderPdf($report, $workOrder));

        $this->attachDocument($report, $workOrder, $path);

        return to_route('intervention-reports.create', $workOrder)->with('status', 'Rapporto salvato: il PDF è pronto da scaricare.');
    }

    public function download(WorkOrder $workOrder): StreamedResponse
    {
        $this->authorizeVisibility($workOrder);
        $path = $workOrder->interventionReport?->document?->path;
        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, basename($path));
    }

    private function authorizeVisibility(WorkOrder $workOrder): void
    {
        abort_unless(app(WorkOrderVisibilityService::class)->canSee(auth()->user(), $workOrder), 404);
    }

    /**
     * Normalizza il JSON dei campi dinamici inviato da Alpine.js, scartando
     * le righe senza etichetta (es. una riga aggiunta e poi lasciata vuota).
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseDetails(string $detailsJson): array
    {
        return collect(json_decode($detailsJson, true) ?: [])
            ->filter(fn ($row) => filled($row['label'] ?? null))
            ->values()
            ->all();
    }

    /**
     * Salva il rapporto (creandolo o aggiornandolo se il tecnico lo sta
     * ricompilando), gli assegna un codice QR univoco se non ne ha ancora
     * uno, e chiude l'ordine di lavoro collegato - tutto o niente: se una
     * di queste scritture fallisse a metà, un ordine di lavoro non deve mai
     * restare "completato" con un rapporto assente, né viceversa.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int, array<string, mixed>>  $details
     */
    private function saveReportAndCloseWorkOrder(WorkOrder $workOrder, array $validated, array $details): InterventionReport
    {
        return DB::transaction(function () use ($workOrder, $validated, $details): InterventionReport {
            $report = InterventionReport::updateOrCreate(
                ['work_order_id' => $workOrder->id],
                [
                    'summary' => $validated['summary'],
                    'details' => $details,
                    'technician_signature' => $validated['technician_signature'],
                    'customer_signature' => $validated['customer_signature'] ?? null,
                    'include_notes' => (bool) ($validated['include_notes'] ?? false),
                    // Ricompilando senza rifirmare resta la firma già raccolta.
                    ...filled($validated['customer_signature_image'] ?? null) ? ['customer_signature_image' => $validated['customer_signature_image']] : [],
                    'status' => 'completed',
                    'completed_at' => now(),
                ]
            );

            // Codice QR testuale univoco del rapporto (placeholder: nessuna
            // libreria di generazione immagini QR è richiesta in questa
            // fase, il valore verrà mostrato come testo/codice nel PDF).
            if (blank($report->qr_payload)) {
                $report->update([
                    'qr_payload' => 'ZN-RPT-'.now()->toDisplayTimezone()->format('Y').'-'.str_pad((string) $report->id, 5, '0', STR_PAD_LEFT),
                ]);
            }

            $workOrder->update(['status' => 'completed']);

            return $report;
        });
    }

    private function renderPdf(InterventionReport $report, WorkOrder $workOrder): string
    {
        return Pdf::loadView('pdf.intervention', [
            'report' => $report,
            'workOrder' => $workOrder,
            'company' => app(CompanyProfile::class),
            'workedSeconds' => $workOrder->workedSeconds(),
            'materials' => $workOrder->materialChecks()->with('material')->get()->pluck('material')->filter(),
            'notes' => $report->include_notes ? $workOrder->notes()->with('user:id,name')->get()->reverse() : collect(),
        ])->setPaper('a4')->output();
    }

    private function storePdf(WorkOrder $workOrder, string $binary): string
    {
        $path = "reports/rapporto-intervento-{$workOrder->id}.pdf";

        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    /**
     * Crea (o riusa, se il rapporto viene rigenerato) il Document collegato
     * al PDF appena salvato su disco, e lo aggancia al rapporto. Entrambe le
     * scritture in un'unica transazione: un rapporto con un document_id che
     * punta a un documento mai salvato sarebbe uno stato incoerente.
     */
    private function attachDocument(InterventionReport $report, WorkOrder $workOrder, string $path): void
    {
        DB::transaction(function () use ($report, $workOrder, $path): void {
            $document = $report->document ?? new Document;
            $document->fill([
                'customer_id' => $workOrder->site->customer_id,
                'title' => "Rapporto intervento #{$workOrder->id}: {$workOrder->title}",
                'type' => 'intervention_report',
                'path' => $path,
            ])->save();

            if ($report->document_id !== $document->id) {
                $report->update(['document_id' => $document->id]);
            }
        });
    }
}
