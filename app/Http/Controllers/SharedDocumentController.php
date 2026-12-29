<?php

namespace App\Http\Controllers;

use App\Enums\DocumentVersionStatus;
use App\Models\DocumentShareLink;
use App\Models\DocumentVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** La pagina pubblica di un file condiviso: nessun accesso, solo il token. */
class SharedDocumentController extends Controller
{
    public function show(string $token): View
    {
        [$link, $version] = $this->resolve($token);

        return view('documents.shared', ['link' => $link, 'version' => $version, 'token' => $token]);
    }

    public function download(Request $request, string $token): StreamedResponse|RedirectResponse
    {
        [$link, $version] = $this->resolve($token);

        if ($link->password !== null && ! Hash::check((string) $request->input('password'), $link->password)) {
            return back()->withErrors(['password' => 'Password non corretta.']);
        }

        abort_unless(Storage::disk($version->storageDisk())->exists($version->path), 404);

        $link->increment('downloads', 1, ['last_downloaded_at' => now()]);

        return Storage::disk($version->storageDisk())->download(
            $version->path,
            (Str::slug($link->document->title) ?: 'documento').'.'.$version->extension(),
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
        );
    }

    /**
     * Un link scaduto, revocato o senza più una versione valida non esiste.
     *
     * @return array{DocumentShareLink, DocumentVersion}
     */
    private function resolve(string $token): array
    {
        $link = DocumentShareLink::query()->where('token_hash', hash('sha256', $token))->with('document.latestVersion')->first();
        $version = $link?->document->latestVersion;

        abort_unless($link?->isUsable() && $version?->status === DocumentVersionStatus::Active, 404);

        return [$link, $version];
    }
}
