<?php

namespace Modules\Sales\Http\Controllers;

use App\Enums\DocumentVersionStatus;
use App\Http\Controllers\Controller;
use App\Models\DocumentVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Sales\Models\AcceptanceLink;

class AcceptanceLinkController extends Controller
{
    public function store(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'between:1,90']]);

        abort_unless(in_array($version->document->type, ['quote', 'contract'], true), 404);

        if ($version->status !== DocumentVersionStatus::Active) {
            return back()->withErrors(['link' => 'Questa versione non è più in vigore: genera il link su quella attuale.']);
        }

        if (AcceptanceLink::query()->where('document_version_id', $version->id)->whereNotNull('decided_at')->exists()) {
            return back()->withErrors(['link' => 'Il cliente ha già risposto a questa versione.']);
        }

        $token = Str::random(48);

        AcceptanceLink::query()->create([
            'document_version_id' => $version->id,
            'token_hash' => AcceptanceLink::hashToken($token),
            'expires_at' => now()->addDays((int) $data['days'])->endOfDay(),
            'created_by_id' => $request->user()->id,
        ]);

        // Il cliente riceve quel numero: da qui in poi non cambia più.
        if ($version->document->number !== null && $version->document->number_locked_at === null) {
            $version->document->update(['number_locked_at' => now()]);
        }

        return back()->with('acceptance_url', route('sales.acceptance.show', $token));
    }

    public function destroy(AcceptanceLink $link): RedirectResponse
    {
        abort_if($link->decided_at !== null, 403, 'Il cliente ha già risposto.');

        $link->update(['revoked_at' => now()]);

        return back()->with('status', 'Link revocato.');
    }
}
