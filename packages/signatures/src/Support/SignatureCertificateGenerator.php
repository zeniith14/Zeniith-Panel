<?php

namespace Modules\Signatures\Support;

use App\Enums\DocumentVersionStatus;
use App\Models\Document;
use App\Models\DocumentVersion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Signatures\Models\SignatureRequest;

/**
 * Genera il certificato PDF di firma elettronica (audit trail + impronte SHA-256 + firme)
 * e lo archivia nello stesso archivio Documenti del core.
 */
final class SignatureCertificateGenerator
{
    public function output(SignatureRequest $request): string
    {
        $request->loadMissing(['document', 'version', 'customer', 'signers', 'events', 'creator:id,name,email']);

        return Pdf::loadView('signatures::certificate-pdf', [
            'signatureRequest' => $request,
        ])->setPaper('a4')->output();
    }

    /** Crea e archivia il certificato PDF nell'archivio Documenti del core e lo collega al documento originale. */
    public function archiveInCoreDocuments(SignatureRequest $request): Document
    {
        $pdf = $this->output($request);
        $disk = (string) config('documents.disk', 'local');
        $slug = Str::slug($request->code, '_');
        $path = "documents/signatures/{$slug}_certificato.pdf";

        Storage::disk($disk)->put($path, $pdf);

        $doc = Document::query()->create([
            'customer_id' => $request->customer_id,
            'source_document_id' => $request->document_id,
            'document_folder_id' => $request->document?->document_folder_id,
            'title' => "Certificato firma {$request->code} — {$request->title}",
            'type' => 'other',
            'number' => $request->code,
            'path' => $path,
        ]);

        DocumentVersion::query()->create([
            'document_id' => $doc->id,
            'version_number' => 1,
            'path' => $path,
            'checksum' => hash('sha256', $pdf),
            'size_bytes' => strlen($pdf),
            'status' => DocumentVersionStatus::Active,
            'generated_at' => now(),
            'generated_by' => $request->created_by,
            'parameters' => [
                'signature_certificate' => true,
                'signature_request_id' => $request->id,
                'original_sha256' => $request->original_sha256,
            ],
        ]);

        // Collega il certificato alla richiesta firma nell'archivio core.
        $doc->links()->firstOrCreate([
            'linkable_type' => 'signature_request',
            'linkable_id' => $request->id,
        ]);

        return $doc;
    }
}
