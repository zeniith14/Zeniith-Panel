<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationCodeController extends Controller
{
    /**
     * Mostra il form dove incollare il codice ricevuto via email.
     */
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return view('auth.verify-email');
    }

    /**
     * Verifica il codice inserito dall'utente.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        $codeMatches = $user->verification_code !== null
            && hash_equals($user->verification_code, $validated['code']);

        $notExpired = $user->verification_code_expires_at !== null
            && $user->verification_code_expires_at->isFuture();

        if (! $codeMatches || ! $notExpired) {
            return back()->withErrors([
                'code' => $notExpired
                    ? 'Il codice inserito non è corretto.'
                    : 'Il codice è scaduto: richiedine uno nuovo.',
            ]);
        }

        $user->forceFill([
            'email_verified_at' => now(),
            'verification_code' => null,
            'verification_code_expires_at' => null,
        ])->save();

        return redirect()->route('dashboard')->with('status', 'Account attivato correttamente. Benvenuto!');
    }
}
