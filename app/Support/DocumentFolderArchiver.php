<?php

namespace App\Support;

use App\Models\CustomerFolderItem;
use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Support\Str;

/**
 * Stesso principio già stabilito per il Business Insight/monitoring report
 * (vedi MonitoringReportArchiver): ogni documento generato (contratto,
 * preventivo, ...) non resta solo nello storage interno di
 * document_versions, ma finisce anche nelle Cartelle del cliente
 * ({Tipo}/{anno}, es. "Preventivi/2026" - stesso livello di "Report" in
 * radice, richiesto esplicitamente il 29/09/2026), cosi da poterlo
 * controllare dal profilo cliente come qualunque altro file archiviato.
 */
class DocumentFolderArchiver
{
    private const TYPE_LABELS = [
        'contract' => 'Contratti',
        'quote' => 'Preventivi',
        'purchase_order' => 'Ordini di acquisto',
        'network_diagram' => 'Schemi funzionali',
        'invoice' => 'Fatture',
        'intervention_report' => 'Rapporti intervento',
        'other' => 'Altri documenti',
    ];

    public function __construct(
        private readonly CustomerFolderManager $folders,
        private readonly CustomerDriveDisk $drive,
    ) {}

    public function archive(DocumentVersion $version, string $contents, string $extension = 'pdf', string $mimeType = 'application/pdf'): CustomerFolderItem
    {
        $document = $version->document;
        $customer = $document->customer;
        $year = (string) ($version->generated_at ?? now())->toDisplayTimezone()->year;

        $parent = $this->folders->resolvePath($customer, [$this->typeLabel($document->type), $year]);
        $stored = $this->drive->putContents($customer, $contents, $extension, $mimeType);

        return $this->folders->putFile($customer, $parent, $this->filename($document, $version, $extension), $stored, $version->generatedBy);
    }

    public function filename(Document $document, DocumentVersion $version, string $extension = 'pdf'): string
    {
        $number = $version->parameters['document_number'] ?? ('DOC-'.$document->id);

        // Nel nome del file "FT-2026/0001" diventa "ft-2026-0001".
        return Str::slug(strtr($number, '/.', '--')).'-v'.$version->version_number.'.'.$extension;
    }

    private function typeLabel(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? Str::ucfirst($type);
    }
}
