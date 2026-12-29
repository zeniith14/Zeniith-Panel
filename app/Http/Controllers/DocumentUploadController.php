<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociateDocumentRequest;
use App\Http\Requests\StoreUploadedDocumentRequest;
use App\Models\Customer;
use App\Models\Document;
use App\Support\DocumentFolderArchiver;
use App\Support\Documents\UploadedFileStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Documenti caricati a mano (schema funzionale, ordine di acquisto scannerizzato,
 * ...) invece che generati da un template - e "documenti non associati": un
 * documento può esistere senza cliente/sede ancora assegnati, e essere
 * associato più tardi. Stesso principio del vecchio archivio "non associati".
 */
class DocumentUploadController extends Controller
{
    public function create(): View
    {
        return view('documents.upload', [
            'customers' => Customer::query()->orderBy('name')->limit(200)->get(),
        ]);
    }

    public function store(StoreUploadedDocumentRequest $request, DocumentFolderArchiver $archiver, UploadedFileStore $files): RedirectResponse
    {
        $file = $request->file('file');
        $contents = file_get_contents($file->getRealPath());
        $extension = strtolower($file->getClientOriginalExtension());

        $document = DB::transaction(function () use ($request, $files, $file): Document {
            $document = Document::create([
                'customer_id' => $request->input('customer_id'),
                'customer_site_id' => $request->input('customer_site_id'),
                'title' => $request->string('title')->toString(),
                'type' => $request->string('type')->toString(),
                'path' => '',
            ]);
            $version = $files->addVersion($document, $file, $request->user());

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
        if ($version !== null && Storage::disk($version->storageDisk())->exists($version->path)) {
            $extension = pathinfo($version->path, PATHINFO_EXTENSION) ?: 'pdf';
            $contents = Storage::disk($version->storageDisk())->get($version->path);
            $folderItem = $archiver->archive($version, $contents, $extension);
            $version->update(['customer_folder_item_id' => $folderItem->id]);
        }

        return redirect()->route('documents.unassigned')->with('status', 'Documento associato al cliente.');
    }
}
