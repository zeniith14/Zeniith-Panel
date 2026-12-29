<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUploadedDocumentRequest;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\DocumentLink;
use App\Models\DocumentShareLink;
use App\Models\DocumentTag;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Documents\UploadedFileStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** La pagina di un documento: cartella, tag, versioni, collegamenti e condivisione. */
class DocumentManageController extends Controller
{
    public function show(Document $document, DocumentLinkRegistry $targets): View
    {
        $document->load(['customer', 'tags', 'versions.generatedBy', 'links', 'shareLinks', 'latestVersion']);

        return view('documents.show', [
            'document' => $document,
            'folders' => DocumentFolder::paths(),
            'targets' => $targets->all(),
            'links' => $document->links->map(fn (DocumentLink $link): array => [
                'link' => $link,
                'label' => $targets->get($link->linkable_type)?->label() ?? $link->linkable_type,
                // Null se il plugin è spento o il record non esiste più.
                'target' => $targets->get($link->linkable_type)?->describe($link->linkable_id),
            ]),
        ]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'document_folder_id' => ['nullable', 'exists:document_folders,id'],
            'tags' => ['nullable', 'string', 'max:500'],
        ]);

        $names = collect(explode(',', (string) ($data['tags'] ?? '')))
            ->map(fn (string $name): string => Str::lower(Str::limit(Str::squish($name), 50, '')))->filter()->unique();

        $document->update(['title' => $data['title'], 'document_folder_id' => $data['document_folder_id'] ?? null]);
        $document->tags()->sync($names->map(fn (string $name): int => DocumentTag::query()->firstOrCreate(['name' => $name])->id)->all());

        return back()->with('status', 'Documento salvato.');
    }

    public function storeVersion(Request $request, Document $document, UploadedFileStore $files): RedirectResponse
    {
        abort_unless($document->isUploaded(), 403, 'I documenti generati dal pannello non si sostituiscono con un file.');
        $request->validate(['file' => StoreUploadedDocumentRequest::fileRules()]);

        $version = $files->addVersion($document, $request->file('file'), $request->user());

        return back()->with('status', "Caricata la versione {$version->version_number}.");
    }

    public function storeLink(Request $request, Document $document, DocumentLinkRegistry $targets): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys($targets->all()))],
            'code' => ['required', 'string', 'max:100'],
        ]);
        $target = $targets->get($data['type']);
        $id = $target->find($data['code']);

        if ($id === null) {
            return back()->withErrors(['code' => "Nessun risultato per \"{$data['code']}\" in {$target->label()}."]);
        }

        $customerId = $target->describe($id)['customer_id'] ?? null;

        if ($document->customer_id !== null && $customerId !== null && $document->customer_id !== $customerId) {
            return back()->withErrors(['code' => 'Appartiene a un altro cliente rispetto al documento.']);
        }

        $document->links()->firstOrCreate(['linkable_type' => $data['type'], 'linkable_id' => $id]);

        // Così il file compare anche nella scheda del cliente.
        if ($document->customer_id === null && $customerId !== null) {
            $document->update(['customer_id' => $customerId]);
        }

        return back()->with('status', 'Collegamento aggiunto.');
    }

    public function destroyLink(Document $document, DocumentLink $link): RedirectResponse
    {
        $link->delete();

        return back()->with('status', 'Collegamento tolto.');
    }

    public function share(Request $request, Document $document): RedirectResponse
    {
        abort_if($document->latestVersion === null, 404);
        $data = $request->validate([
            'days' => ['required', 'integer', 'between:1,90'],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);
        $token = Str::random(48);

        $document->shareLinks()->create([
            'token_hash' => hash('sha256', $token),
            'password' => $data['password'] ?? null,
            'expires_at' => now()->addDays((int) $data['days']),
            'created_by' => $request->user()->id,
        ]);

        // L'indirizzo si vede solo adesso: nel database c'è solo l'impronta del token.
        return back()->with('share_url', route('documents.share.show', $token));
    }

    public function revoke(Document $document, DocumentShareLink $shareLink): RedirectResponse
    {
        $shareLink->update(['revoked_at' => now()]);

        return back()->with('status', 'Link revocato.');
    }
}
