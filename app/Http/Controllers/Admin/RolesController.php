<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderRolesRequest;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Gestione delle "azioni" (i ruoli spatie/laravel-permission): un root
 * crea un'azione (es. "Tecnico", "Project Manager"), decide esattamente
 * cosa può vedere/creare/modificare/eliminare per ogni pagina, e poi la
 * assegna a uno o più utenti da Admin\UsersController. Riservato al
 * superutente root (vedi middleware 'root' su queste rotte) - un'azione
 * non può mai concedere questo potere a se stessa.
 */
class RolesController extends Controller
{
    public function index(): View
    {
        // Ordine = gerarchia (sezione 11 della guida, stile Discord): la
        // prima azione dell'elenco è quella con più autorità. A parità di
        // position (es. tutte a 0, il default finché nessuno la
        // riordina), il nome resta il criterio secondario per un elenco
        // comunque stabile e prevedibile.
        $roles = Role::withCount('users')->orderByDesc('position')->orderBy('name')->get();

        return view('admin.roles.index', [
            'roles' => $roles,
        ]);
    }

    /**
     * Salva il nuovo ordine (gerarchia) dopo un trascinamento nella pagina
     * "Azioni e permessi" - il primo id ricevuto è quello con più autorità.
     */
    public function reorder(ReorderRolesRequest $request): JsonResponse
    {
        $orderedIds = $request->validated('order');
        $total = count($orderedIds);

        foreach ($orderedIds as $index => $roleId) {
            Role::whereKey($roleId)->update(['position' => $total - $index]);
        }

        return response()->json(['status' => 'ok']);
    }

    public function create(): View
    {
        return view('admin.roles.create', [
            'role' => null,
            'modules' => PermissionCatalog::modules(),
            'selectedPermissions' => [],
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $role = DB::transaction(function () use ($request) {
            $role = Role::create([
                'name' => $request->validated('name'),
                'guard_name' => 'web',
                // Una nuova azione nasce in cima alla gerarchia esistente:
                // di default vede il lavoro di tutte le azioni già create,
                // riordinabile in qualunque momento dalla pagina.
                'position' => (Role::max('position') ?? 0) + 1,
            ]);
            $role->syncPermissions($request->validated('permissions') ?? []);

            return $role;
        });

        return redirect()
            ->route('admin.roles.index')
            ->with('status', "Azione «{$role->name}» creata correttamente.");
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', [
            'role' => $role,
            'modules' => PermissionCatalog::modules(),
            'selectedPermissions' => $role->permissions->pluck('name')->all(),
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        DB::transaction(function () use ($request, $role) {
            $role->update(['name' => $request->validated('name')]);

            // Quelli che la pagina non mostra (es. di un plugin spento) non
            // sono stati tolti dall'utente: restano assegnati.
            $hidden = $role->permissions->pluck('name')->diff(PermissionCatalog::allPermissionNames());
            $role->syncPermissions([...$request->validated('permissions') ?? [], ...$hidden]);
        });

        return redirect()
            ->route('admin.roles.index')
            ->with('status', "Azione «{$role->name}» aggiornata correttamente.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $role->delete();

        return back()->with('status', "Azione «{$role->name}» eliminata.");
    }
}
