<?php

namespace App\Services\Documents;

use App\Enums\DocumentVersionStatus;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Support\DocumentFolderArchiver;
use App\Support\Documents\QuoteGenerationRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Genera un preventivo: a differenza del contratto non c'e' ancora un
 * servizio attivo su cui appoggiarsi, quindi ogni generazione crea un nuovo
 * Document (non una nuova versione di uno esistente) - un preventivo
 * rivisto e' commercialmente un'offerta nuova, non una correzione formale.
 */
class QuoteGeneratorService
{
    private const DISK = 'local';

    public function __construct(
        private QuoteContextBuilder $contextBuilder,
        private PlaceholderRenderer $renderer,
        private DocumentFolderArchiver $folderArchiver,
    ) {}

    /**
     * @throws MissingPlaceholderDataException
     */
    public function generate(QuoteGenerationRequest $request): DocumentVersion
    {
        if (! $request->template->is_active) {
            throw new InvalidArgumentException('Il template selezionato non è attivo.');
        }
        if ($request->site->customer === null) {
            throw new InvalidArgumentException('La sede non è collegata a un cliente.');
        }
        if (! in_array($request->documentType, ['quote', 'purchase_order'], true)) {
            throw new InvalidArgumentException('Tipo di documento non valido.');
        }

        $request->template->loadMissing('sections');
        $context = $this->contextBuilder->build($request);
        $storedPath = null;
        $numberPrefix = $request->documentType === 'purchase_order' ? 'ORD' : 'PRV';

        try {
            $version = DB::transaction(function () use ($request, $context, $numberPrefix, &$storedPath): DocumentVersion {
                $document = Document::query()->create([
                    'customer_id' => $request->site->customer_id,
                    'customer_site_id' => $request->site->id,
                    'document_template_id' => $request->template->id,
                    'type' => $request->documentType,
                    'title' => $request->template->name.' - '.$request->site->name,
                    'path' => '',
                ]);

                $generatedAt = now();
                $context['document'] = [
                    'number' => sprintf('%s-%s-%06d', $numberPrefix, $generatedAt->format('Y'), $document->id),
                    'version' => 1,
                    'date' => $generatedAt->format('d/m/Y'),
                    'operator' => $request->operator->name,
                ];

                $fullBody = $request->template->fullBody();
                $context = $this->renderer->applyCalculations($context);
                $html = $this->renderer->render($fullBody, $context);
                $pdf = $this->renderPdf($html);

                $storedPath = sprintf('quotes/%d/%d-v1-%s.pdf', $document->customer_id, $document->id, Str::random(8));
                Storage::disk(self::DISK)->put($storedPath, $pdf);

                $version = $document->versions()->create([
                    'version_number' => 1,
                    'status' => DocumentVersionStatus::Active,
                    'path' => $storedPath,
                    'checksum' => hash('sha256', $pdf),
                    'size_bytes' => strlen($pdf),
                    'generated_by_id' => $request->operator->id,
                    'generated_at' => $generatedAt,
                    'parameters' => [
                        'template_id' => $request->template->id,
                        'template_checksum' => hash('sha256', $fullBody),
                        'manual_values' => $request->manualValues,
                        'document_number' => $context['document']['number'],
                    ],
                ]);

                $document->update(['path' => $storedPath]);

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

        return $version;
    }

    private function renderPdf(string $html): string
    {
        return Pdf::setOptions(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->loadView('pdf.contract', ['html' => $html])
            ->setPaper('a4', 'portrait')
            ->output();
    }
}
