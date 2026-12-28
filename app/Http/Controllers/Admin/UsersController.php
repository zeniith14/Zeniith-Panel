<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserInviteRequest;
use App\Http\Requests\UpdateUserRoleRequest;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Gestione utenti - riservata al root (vedi middleware 'root' in
 * routes/web.php). Da qui un root decide chi, tra i colleghi registrati,
 * è a sua volta root (vede/fa tutto) e quali "azioni" (ruoli
 * spatie/laravel-permission, create in Admin\RolesController) ha ogni
 * utente non-root - un utente può avere più azioni insieme.
 */
class UsersController extends Controller
{
    public function index(): View
    {
        $users = User::with('roles')->orderBy('name')->get();
        // 'permissions' eager-caricato: serve al componente
        // <x-permission-picker> per calcolare l'anteprima "cosa vede"
        // lato client senza una query per ogni azione ad ogni apertura
        // di modale.
        $roles = Role::with('permissions')->orderBy('name')->get();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'modules' => PermissionCatalog::modules(),
        ]);
    }

    /**
     * Flusso "Aggiungi persona al team": crea l'account E assegna le azioni
     * nella stessa schermata (vedi admin.users.index), invece delle due
     * pagine separate di prima (la persona si registrava da sola su
     * /register, poi un root le assegnava un'azione qui). La password vera
     * la sceglie la persona invitata dal link che riceve via email -
     * qui viene solo generata una password casuale inutilizzabile, mai
     * comunicata a nessuno (nemmeno al root che la crea).
     */
    public function store(StoreUserInviteRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $wantsRoot = $request->boolean('root');

        $user = DB::transaction(function () use ($validated, $wantsRoot): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(40)),
            ]);

            $user->forceFill(['role' => $wantsRoot ? 'root' : 'user'])->save();

            if (! $wantsRoot) {
                $azioni = Role::whereIn('id', $validated['azioni'] ?? [])->get();
                $user->syncRoles($azioni);
            }

            return $user;
        });

        $user->issueInviteToken();

        return back()->with('status', "Invito inviato a {$user->email}.");
    }

    /**
     * Per un invito scaduto (link cliccato dopo 7 giorni) o mai arrivato
     * (email finita nello spam, indirizzo sbagliato corretto dopo):
     * rigenera il link e lo rimanda, senza dover eliminare e ricreare
     * l'account (che perderebbe le azioni già assegnate).
     */
    public function resendInvite(User $user): RedirectResponse
    {
        abort_unless($user->hasPendingInvite(), 404);

        $user->issueInviteToken();

        return back()->with('status', "Invito reinviato a {$user->email}.");
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $wantsRoot = $request->boolean('root');

        // Evita che l'ultimo root rimasto tolga il ruolo a se stesso,
        // restando tutti bloccati fuori da Gestione utenti.
        if ($user->id === $request->user()->id
            && ! $wantsRoot
            && User::where('role', 'root')->count() <= 1) {
            return back()->withErrors([
                'root' => 'Non puoi toglierti il ruolo di root: saresti l\'ultimo rimasto.',
            ]);
        }

        // Due scritture collegate (colonna 'role' + pivot delle azioni):
        // un fallimento a metà lascerebbe l'utente in uno stato ambiguo
        // (es. marcato root ma con ancora azioni residue assegnate, o
        // viceversa) - tutto o niente.
        DB::transaction(function () use ($user, $wantsRoot, $validated): void {
            // update() ignorerebbe silenziosamente 'role': non è (di
            // proposito) mass-assignabile tramite l'attributo #[Fillable]
            // del model, per evitare che finisca per sbaglio in un form
            // pubblico. Qui siamo dietro al middleware 'root', quindi
            // forceFill è sicuro.
            $user->forceFill(['role' => $wantsRoot ? 'root' : 'user'])->save();

            // Risolviamo esplicitamente i modelli Role dagli id: passare
            // stringhe numeriche (così arrivano da una checkbox HTML, es.
            // "2") a syncRoles() rischia di essere interpretato come "cerca
            // un ruolo che si chiama letteralmente '2'" invece che "l'id
            // 2", a seconda di come spatie interpreta il tipo - niente
            // ambiguità così.
            $azioni = Role::whereIn('id', $validated['azioni'] ?? [])->get();
            $user->syncRoles($azioni);
        });

        return back()->with('status', "Permessi di {$user->name} aggiornati.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors([
                'user' => 'Non puoi eliminare il tuo account dalla Gestione utenti.',
            ]);
        }

        $userName = $user->name;
        $user->delete();

        return back()->with('status', "Utente {$userName} eliminato.");
    }
}
