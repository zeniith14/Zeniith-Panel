<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

/**
 * Pagina pubblica (non autenticata) raggiunta dal link nell'email di invito
 * ("Aggiungi persona al team", vedi Admin\UsersController::store() e
 * User::issueInviteToken()) - qui la persona invitata sceglie la propria
 * password e attiva l'account, senza mai dover passare da /register né
 * conoscere una password provvisoria assegnata da qualcun altro.
 */
class AcceptInviteController extends Controller
{
    public function show(string $token): View|RedirectResponse
    {
        $user = $this->findValidInvite($token);

        if (! $user) {
            return redirect()
                ->route('login')
                ->with('status', 'Questo link di invito non è valido o è scaduto: chiedi a chi ti ha invitato di generarne uno nuovo.');
        }

        return view('auth.accept-invite', ['user' => $user, 'token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $user = $this->findValidInvite($token);

        if (! $user) {
            return redirect()
                ->route('login')
                ->with('status', 'Questo link di invito non è valido o è scaduto: chiedi a chi ti ha invitato di generarne uno nuovo.');
        }

        $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user->completeInvite($request->string('password')->value());

        Auth::login($user);

        return redirect(route('dashboard', absolute: false))
            ->with('status', 'Account attivato: benvenuto su Zeniith Panel.');
    }

    private function findValidInvite(string $token): ?User
    {
        $user = User::query()
            ->where('invite_token_hash', hash('sha256', $token))
            ->first();

        return $user && $user->inviteTokenIsValid($token) ? $user : null;
    }
}
