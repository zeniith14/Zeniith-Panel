<?php

namespace Modules\Sales\Http\Controllers;

use App\Enums\DocumentVersionStatus;
use App\Http\Controllers\Controller;
use App\Mail\DocumentVersionMail;
use App\Models\DocumentVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Sales\Models\AcceptanceLink;

class AcceptanceLinkController extends Controller
{
    public function store(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'between:1,90']]);

        if ($error = $this->refusal($version)) {
            return back()->withErrors(['link' => $error]);
        }

        return back()->with('acceptance_url', $this->createLink($request, $version, (int) $data['days']));
    }

    /** Il documento per email insieme al link per rispondere, in un passaggio solo. */
    public function send(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', 'email', 'max:255'],
            'days' => ['required', 'integer', 'between:1,90'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($error = $this->refusal($version)) {
            return back()->withErrors(['link' => $error]);
        }

        abort_unless(Storage::disk($version->storageDisk())->exists($version->path), 404);

        // Il link nuovo sostituisce quelli ancora aperti mandati prima.
        AcceptanceLink::query()->where('document_version_id', $version->id)->whereNull('decided_at')->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        Mail::to($data['to'])->send(new DocumentVersionMail($version, $data['note'] ?? null, $this->createLink($request, $version, (int) $data['days'])));

        return back()->with('status', "Documento inviato a {$data['to']} con il link per rispondere.");
    }

    private function refusal(DocumentVersion $version): ?string
    {
        abort_unless(in_array($version->document->type, ['quote', 'contract'], true), 404);

        if ($version->status !== DocumentVersionStatus::Active) {
            return 'Questa versione non è più in vigore: genera il link su quella attuale.';
        }

        if (AcceptanceLink::query()->where('document_version_id', $version->id)->whereNotNull('decided_at')->exists()) {
            return 'Il cliente ha già risposto a questa versione.';
        }

        return null;
    }

    private function createLink(Request $request, DocumentVersion $version, int $days): string
    {
        $token = Str::random(48);

        AcceptanceLink::query()->create([
            'document_version_id' => $version->id,
            'token_hash' => AcceptanceLink::hashToken($token),
            'expires_at' => now()->addDays($days)->endOfDay(),
            'created_by_id' => $request->user()->id,
        ]);

        // Il cliente riceve quel numero: da qui in poi non cambia più.
        if ($version->document->number !== null && $version->document->number_locked_at === null) {
            $version->document->update(['number_locked_at' => now()]);
        }

        return route('sales.acceptance.show', $token);
    }

    public function destroy(AcceptanceLink $link): RedirectResponse
    {
        abort_if($link->decided_at !== null, 403, 'Il cliente ha già risposto.');

        $link->update(['revoked_at' => now()]);

        return back()->with('status', 'Link revocato.');
    }
}
