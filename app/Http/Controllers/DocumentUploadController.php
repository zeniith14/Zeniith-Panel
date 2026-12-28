<?php

namespace App\Http\Controllers;

use App\Enums\DocumentVersionStatus;
use App\Http\Requests\AssociateDocumentRequest;
use App\Http\Requests\StoreUploadedDocumentRequest;
use App\Models\Customer;
use App\Models\Document;
use App\Support\DocumentFolderArchiver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Documenti caricati a mano (schema funzionale, ordine di acquisto scannerizzato,
 * ...) invece che generati da un template - e "documenti non associati": un
 * documento può esistere senza cliente/sede ancora assegnati, e essere
 * associato più tardi. Stesso principio del vecchio archivio "non associati".
 */
class DocumentUploadController extends Controller
{
    private const DISK = 'local';

    public function create(): View
    {
        return view('documents.upload', [
            'customers' => Customer::query()->orderBy('name')->limit(200)->get(),
        ]);
    }

    public function store(StoreUploadedDocumentRequest $request, DocumentFolderArchiver $archiver): RedirectResponse
    {
        $file = $request->file('file');
        $contents = file_get_contents($file->getRealPath());
        $extension = strtolower($file->getClientOriginalExtension());

        $document = DB::transaction(function () use ($request, $file, $contents, $extension): Document {
            $document = Document::create([
                'customer_id' => $request->input('customer_id'),
                'customer_site_id' => $request->input('customer_site_id'),
                'title' => $request->string('title')->toString(),
                'type' => $request->string('type')->toString(),
                'path' => '',
            ]);

            $storedPath = sprintf('uploads/%d/%s-%s.%s', $document->id, Str::slug($request->string('title')->toString()), Str::random(8), $extension);
            Storage::disk(self::DISK)->put($storedPath, $contents);

            $version = $document->versions()->create([
                'version_number' => 1,
                'status' => DocumentVersionStatus::Active,
                'path' => $storedPath,
                'checksum' => hash('sha256', $contents),
                'size_bytes' => strlen($contents),
                'generated_by_id' => $request->user()->id,
                'generated_at' => now(),
                'parameters' => ['uploaded' => true, 'original_filename' => $file->getClientOriginalName()],
            ]);

            $document->update(['path' => $storedPath]);

            return $document->setRelation('versions', collect([$version]));
        });

        if ($document->customer_id !== null) {
            $version = $document->versions->first();
            $folderItem = $archiver->archive($version, $contents, $extension, $file->getMimeType() ?: 'application/octet-stream');
            $version->update(['customer_folder_item_id' => $folderItem->id]);
        }

        return redirect()->route('documents.index')->with('status', 'Documento caricato.');
    }

    public function unassigned(): View
    {
        return view('documents.unassigned', [
            'documents' => Document::query()->whereNull('customer_id')
                ->with('versions')->latest()->paginate(20),
            'customers' => Customer::query()->orderBy('name')->limit(200)->get(),
        ]);
    }

    public function associate(AssociateDocumentRequest $request, Document $document, DocumentFolderArchiver $archiver): RedirectResponse
    {
        abort_if($document->customer_id !== null, 409, 'Il documento è già associato a un cliente.');

        $document->update([
            'customer_id' => $request->input('customer_id'),
            'customer_site_id' => $request->input('customer_site_id'),
        ]);

        $version = $document->versions()->latest('version_number')->first();
        if ($version !== null && Storage::disk(self::DISK)->exists($version->path)) {
            $extension = pathinfo($version->path, PATHINFO_EXTENSION) ?: 'pdf';
            $contents = Storage::disk(self::DISK)->get($version->path);
            $folderItem = $archiver->archive($version, $contents, $extension);
            $version->update(['customer_folder_item_id' => $folderItem->id]);
        }

        return redirect()->route('documents.unassigned')->with('status', 'Documento associato al cliente.');
    }
}
