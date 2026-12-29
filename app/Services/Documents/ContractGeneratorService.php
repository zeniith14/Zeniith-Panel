<?php

namespace App\Services\Documents;

use App\Enums\DocumentVersionStatus;
use App\Events\ContractVersionGenerated;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\WorkOrderAuditLog;
use App\Support\DocumentFolderArchiver;
use App\Support\Documents\ContractGenerationRequest;
use App\Support\Sales\CustomerSnapshot;
use App\Support\Sales\DocumentTotals;
use App\Support\Sales\LineBuilder;
use App\Support\Sequences\SequenceGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class ContractGeneratorService
{
    private const DISK = 'local';

    public function __construct(
        private PlaceholderContextBuilder $contextBuilder,
        private PlaceholderRenderer $renderer,
        private WorkOrderAuditLog $audit,
        private DocumentFolderArchiver $folderArchiver,
        private SequenceGenerator $sequences,
        private LineBuilder $lines,
    ) {}

    /**
     * Genera una nuova versione del contratto per il servizio indicato. La
     * prima chiamata crea il Document; le successive (rigenerazione) ne
     * aggiungono una versione, marcando "sostituita" la precedente attiva.
     *
     * @throws MissingPlaceholderDataException
     */
    public function generate(ContractGenerationRequest $request): DocumentVersion
    {
        $assignment = $request->assignment->loadMissing('site.customer');
        $site = $assignment->site;
        $customer = $site->customer;

        if ($assignment->status === 'released') {
            throw new InvalidArgumentException('Il servizio è cessato: il contratto è archiviato e non può essere rigenerato.');
        }
        if (! $request->template->is_active) {
            throw new InvalidArgumentException('Il template selezionato non è attivo.');
        }
        if ($request->workOrder !== null && $request->workOrder->customer_site_id !== $site->id) {
            throw new InvalidArgumentException('L\'ordine di lavoro non appartiene alla sede del servizio.');
        }
        if ($request->sourceQuote !== null && $request->sourceQuote->customer_id !== $customer->id) {
            throw new InvalidArgumentException('Il preventivo di origine non appartiene a questo cliente.');
        }

        $request->template->loadMissing('sections');
        $context = $this->contextBuilder->build($assignment);

        $storedPath = null;
        $newTotals = $request->lines !== [] ? $this->lines->build($request->lines, $customer) : null;

        try {
            $version = DB::transaction(function () use ($request, $assignment, $customer, $context, $newTotals, &$storedPath): DocumentVersion {
                $document = Document::query()->firstOrCreate([
                    'customer_id' => $customer->id,
                    'document_template_id' => $request->template->id,
                    'site_assignment_id' => $assignment->id,
                    'type' => 'contract',
                ], [
                    'title' => $request->template->name.' - '.$assignment->site->name,
                    'path' => '',
                    'customer_site_id' => $assignment->customer_site_id,
                    'source_document_id' => $request->sourceQuote?->id,
                ]);

                // Il lock sulla riga serializza le generazioni concorrenti: niente numeri di versione duplicati.
                $document = Document::query()->lockForUpdate()->findOrFail($document->id);
                $versionNumber = ((int) $document->versions()->max('version_number')) + 1;
                $generatedAt = now();

                // Il numero è del contratto: le versioni successive lo tengono.
                if ($document->number === null) {
                    $document->update(['number' => $this->sequences->next('contract')]);
                }

                $context['document'] = [
                    'number' => $document->number,
                    'version' => $versionNumber,
                    'date' => $generatedAt->toDisplayTimezone()->format('d/m/Y'),
                    'operator' => $request->operator->name,
                ];

                $totals = $newTotals
                    ?? ($document->versions()->first() ?? $request->sourceQuote?->latestVersion)?->storedTotals()
                    ?? DocumentTotals::fromStored([], []);

                $fullBody = $request->template->fullBody();
                $context = $this->renderer->applyCalculations($context);
                $html = $this->renderer->render($fullBody, $context);
                $pdf = $this->renderPdf($html, $totals);

                $storedPath = sprintf('contracts/%d/%d-v%d-%s.pdf', $document->customer_id, $document->id, $versionNumber, Str::random(8));
                Storage::disk(self::DISK)->put($storedPath, $pdf);

                $document->versions()->where('status', DocumentVersionStatus::Active)
                    ->update(['status' => DocumentVersionStatus::Superseded]);

                $version = $document->versions()->create([
                    'version_number' => $versionNumber,
                    'status' => DocumentVersionStatus::Active,
                    'path' => $storedPath,
                    'checksum' => hash('sha256', $pdf),
                    'size_bytes' => strlen($pdf),
                    'work_order_id' => $request->workOrder?->id,
                    'generated_by_id' => $request->operator->id,
                    'generated_at' => $generatedAt,
                    'billing_snapshot' => CustomerSnapshot::of($customer),
                    'parameters' => [
                        'template_id' => $request->template->id,
                        'template_checksum' => hash('sha256', $fullBody),
                        'site_assignment_id' => $assignment->id,
                        'work_order_id' => $request->workOrder?->id,
                        'source_document_id' => $request->sourceQuote?->id,
                        'document_number' => $context['document']['number'],
                    ],
                ]);

                $version->saveTotals($totals);
                $document->update(['path' => $storedPath]);

                // Ogni documento generato finisce anche nelle Cartelle del cliente, cosi da poterlo controllare dal suo profilo.
                $folderItem = $this->folderArchiver->archive($version, $pdf);
                $version->update(['customer_folder_item_id' => $folderItem->id]);

                return $version;
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk(self::DISK)->delete($storedPath);
            }

            throw $e;
        }

        if ($request->workOrder !== null) {
            $this->audit->record($request->workOrder, 'contract_generated', ['document' => $version->parameters['document_number'] ?? null, 'version' => $version->version_number], $request->operator);
        }

        ContractVersionGenerated::dispatch($version);

        return $version;
    }

    /**
     * Annulla una versione senza cancellarne il file né lo storico.
     */
    public function void(DocumentVersion $version, User $operator, string $reason): DocumentVersion
    {
        if ($version->status === DocumentVersionStatus::Voided) {
            throw new InvalidArgumentException('La versione è già annullata.');
        }

        $version->update([
            'status' => DocumentVersionStatus::Voided,
            'voided_by_id' => $operator->id,
            'voided_at' => now(),
            'void_reason' => $reason,
        ]);

        return $version;
    }

    /**
     * DomPDF senza risorse remote e con parser HTML5: nessuna fetch di rete
     * durante il rendering e memoria proporzionale al solo testo del contratto.
     */
    private function renderPdf(string $html, DocumentTotals $totals): string
    {
        return Pdf::setOptions(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->loadView('pdf.contract', ['html' => $html, 'totals' => $totals])
            ->setPaper('a4', 'portrait')
            ->output();
    }
}
