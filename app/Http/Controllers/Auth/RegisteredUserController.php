<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Auto-registrazione pubblica, tenuta solo per creare il primissimo
 * account quando il gestionale è ancora vuoto (vedi sezione 3 della guida:
 * "Oppure, se hai già un utente registrato tramite il form di
 * registrazione..."). Da quando esiste il flusso "Aggiungi persona al
 * team" (Admin\UsersController::store()), aggiungere qualcuno al team
 * passa sempre da un invito di un root - non serve più, e non deve
 * restare aperta a chiunque, una volta che il primo account esiste
 * davvero: un gestionale interno di un ISP non deve accettare iscrizioni
 * pubbliche indefinitamente.
 */
class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View|RedirectResponse
    {
        if ($this->registrationIsClosed()) {
            return redirect()->route('login')->with('status', 'La registrazione pubblica è disattivata: chiedi a un amministratore di invitarti al team.');
        }

        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        abort_if($this->registrationIsClosed(), 403);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    private function registrationIsClosed(): bool
    {
        return User::query()->exists();
    }
}
