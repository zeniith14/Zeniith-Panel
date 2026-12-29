<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInterventionReportRequest;
use App\Models\Document;
use App\Models\InterventionReport;
use App\Models\WorkOrder;
use App\Services\WorkOrderVisibilityService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class InterventionReportsController extends Controller
{
    /**
     * Form dinamico compilato dal tecnico al termine dell'intervento.
     */
    public function create(WorkOrder $workOrder): View
    {
        $this->authorizeVisibility($workOrder);
        abort_if($workOrder->customer_site_id === null, 422, 'Associa un cliente al work order prima di compilare il rapporto.');

        $workOrder->load('site.customer', 'interventionReport');

        return view('intervention-reports.create', [
            'workOrder' => $workOrder,
            'report' => $workOrder->interventionReport,
        ]);
    }

    /**
     * Salva il rapporto, genera il PDF con DomPDF e lo restituisce in
     * download (Content-Disposition: attachment) come risposta diretta
     * del submit del form, senza bisogno di chiamate AJAX aggiuntive.
     */
    public function store(StoreInterventionReportRequest $request, WorkOrder $workOrder): Response
    {
        $this->authorizeVisibility($workOrder);
        abort_if($workOrder->customer_site_id === null, 422, 'Associa un cliente al work order prima di compilare il rapporto.');

        $validated = $request->validated();
        $details = $this->parseDetails($validated['details_json'] ?? '[]');

        $report = $this->saveReportAndCloseWorkOrder($workOrder, $validated, $details);

        $workOrder->load('site.customer');
        $binary = $this->renderPdf($report, $workOrder);
        $path = $this->storePdf($workOrder, $binary);

        $this->attachDocument($report, $workOrder, $path);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.basename($path).'"',
        ]);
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
