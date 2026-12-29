<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Sales\Models\AcceptanceLink;
use Modules\Sales\Support\AcceptanceDecision;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le pagine che apre il cliente, senza accesso. Aprire il link non cambia
 * nulla (lo fanno anche i programmi di posta): si risponde solo col pulsante.
 */
class PublicAcceptanceController extends Controller
{
    public function show(string $token): View
    {
        $link = $this->find($token);

        return view('sales::public.show', ['link' => $link, 'document' => $link->version->document, 'token' => $token]);
    }

    public function pdf(string $token): StreamedResponse
    {
        $link = $this->find($token);
        abort_unless(Storage::disk('local')->exists($link->version->path), 404);

        return Storage::disk('local')->response($link->version->path, 'documento.pdf');
    }

    public function decide(Request $request, string $token, AcceptanceDecision $decisions): RedirectResponse
    {
        $link = $this->find($token);

        $data = $request->validate([
            'decision' => ['required', Rule::in([AcceptanceLink::ACCEPTED, AcceptanceLink::REJECTED])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Conferma di aver letto il documento.']);

        $recorded = $decisions->record($link, $data['decision'], [
            'name' => $data['name'],
            'email' => $data['email'],
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $back = to_route('sales.acceptance.show', $token);

        return $recorded ? $back : $back->withErrors(['decision' => 'La risposta non è stata registrata: il documento ha già avuto risposta o non è più disponibile.']);
    }

    /** Un link sbagliato, scaduto o revocato risponde sempre allo stesso modo. */
    private function find(string $token): AcceptanceLink
    {
        $link = AcceptanceLink::query()->with('version.document')->where('token_hash', AcceptanceLink::hashToken($token))->first();

        abort_if($link === null || ! $link->isReadable(), 404);

        return $link;
    }
}
