<?php

namespace App\Services\Documents;

use App\Enums\DocumentVersionStatus;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Support\DocumentFolderArchiver;
use App\Support\Documents\QuoteGenerationRequest;
use App\Support\Sequences\SequenceGenerator;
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
        private SequenceGenerator $sequences,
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

        return $this->storing(function (?string &$storedPath) use ($request, $context): DocumentVersion {
            $number = $request->documentType === 'purchase_order'
                ? $this->sequences->next('order')
                : $request->number ?? $this->sequences->next('quote');
            $document = Document::query()->create([
                'number' => $number,
                'customer_id' => $request->site->customer_id,
                'customer_site_id' => $request->site->id,
                'document_template_id' => $request->template->id,
                'type' => $request->documentType,
                'title' => $request->template->name.' - '.$request->site->name,
                'path' => '',
            ]);

            return $this->storeVersion($document, $number, 1, $request, $context, $storedPath);
        });
    }

    /**
     * Corregge il numero di un preventivo ancora in bozza. Il numero è
     * stampato sul PDF, quindi si genera una nuova versione con il modello e
     * i dati di adesso; quella vecchia resta nello storico come sostituita.
     *
     * @throws MissingPlaceholderDataException
     */
    public function renumber(Document $quote, string $number, User $operator): DocumentVersion
    {
        return $this->storing(function (?string &$storedPath) use ($quote, $number, $operator): DocumentVersion {
            $document = Document::query()->lockForUpdate()->findOrFail($quote->id);

            if (! $document->canRenumber()) {
                throw new InvalidArgumentException('Il numero non si può più cambiare: il preventivo è già stato inviato, annullato o usato per un contratto.');
            }

            $previous = $document->latestVersion;
            $request = new QuoteGenerationRequest(
                $document->template->loadMissing('sections'),
                $document->customerSite,
                $operator,
                $previous->parameters['manual_values'] ?? [],
            );

            $document->update(['number' => $number]);
            $document->versions()->where('status', DocumentVersionStatus::Active)->update(['status' => DocumentVersionStatus::Superseded]);

            return $this->storeVersion($document, $number, $previous->version_number + 1, $request, $this->contextBuilder->build($request), $storedPath);
        });
    }

    /** @param array<string, mixed> $context */
    private function storeVersion(Document $document, string $number, int $versionNumber, QuoteGenerationRequest $request, array $context, ?string &$storedPath): DocumentVersion
    {
        $generatedAt = now();
        $context['document'] = [
            'number' => $number,
            'version' => $versionNumber,
            'date' => $generatedAt->format('d/m/Y'),
            'operator' => $request->operator->name,
        ];

        $fullBody = $request->template->fullBody();
        $context = $this->renderer->applyCalculations($context);
        $html = $this->renderer->render($fullBody, $context);
        $pdf = $this->renderPdf($html);

        $storedPath = sprintf('quotes/%d/%d-v%d-%s.pdf', $document->customer_id, $document->id, $versionNumber, Str::random(8));
        Storage::disk(self::DISK)->put($storedPath, $pdf);

        $version = $document->versions()->create([
            'version_number' => $versionNumber,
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
                'document_number' => $number,
            ],
        ]);

        $document->update(['path' => $storedPath]);

        $folderItem = $this->folderArchiver->archive($version, $pdf);
        $version->update(['customer_folder_item_id' => $folderItem->id]);

        return $version;
    }

    /**
     * Esegue in transazione e, se qualcosa fallisce, toglie anche il PDF già scritto.
     *
     * @param  callable(?string&): DocumentVersion  $store
     */
    private function storing(callable $store): DocumentVersion
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($store, &$storedPath): DocumentVersion {
                return $store($storedPath);
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk(self::DISK)->delete($storedPath);
            }

            throw $e;
        }
    }

    private function renderPdf(string $html): string
    {
        return Pdf::setOptions(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->loadView('pdf.contract', ['html' => $html])
            ->setPaper('a4', 'portrait')
            ->output();
    }
}
