<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderRolesRequest;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Support\PermissionCatalog;
use App\Support\Roles\RoleTemplate;
use App\Support\Roles\RoleTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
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
    public function index(RoleTemplates $templates): View
    {
        // Ordine = gerarchia (sezione 11 della guida, stile Discord): la
        // prima azione dell'elenco è quella con più autorità. A parità di
        // position (es. tutte a 0, il default finché nessuno la
        // riordina), il nome resta il criterio secondario per un elenco
        // comunque stabile e prevedibile.
        $roles = Role::withCount('users')->orderByDesc('position')->orderBy('name')->get();

        return view('admin.roles.index', [
            'roles' => $roles,
            'templates' => $templates->all()->filter(fn (RoleTemplate $template): bool => $template->permissions !== [])
                ->map(function (RoleTemplate $template) use ($roles): array {
                    $role = $roles->first(fn (Role $role): bool => mb_strtolower($role->name) === mb_strtolower($template->name));

                    return [
                        'template' => $template,
                        'role' => $role,
                        'missing' => $role === null ? [] : array_values(array_diff($template->permissions, $role->permissions->pluck('name')->all())),
                    ];
                }),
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

    /**
     * Crea il ruolo pronto, o aggiunge a quello con lo stesso nome i permessi
     * che gli mancano (per esempio dopo aver acceso un plugin). Non toglie mai
     * nulla. Il ruolo nuovo nasce in fondo alla gerarchia: chi lo riceve non
     * vede il lavoro di nessun altro finché un root non lo sposta.
     */
    public function fromTemplate(RoleTemplates $templates, string $template): RedirectResponse
    {
        $template = $templates->all()->get($template);
        abort_if($template === null || $template->permissions === [], 404);

        $role = DB::transaction(function () use ($template): Role {
            $role = Role::query()->where('guard_name', 'web')->whereRaw('lower(name) = ?', [mb_strtolower($template->name)])->first()
                ?? Role::create(['name' => $template->name, 'guard_name' => 'web', 'position' => 0]);

            foreach ($template->permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            $role->givePermissionTo($template->permissions);

            return $role;
        });

        return redirect()
            ->route('admin.roles.index')
            ->with('status', $role->wasRecentlyCreated
                ? "Ruolo «{$role->name}» creato correttamente."
                : "Permessi aggiunti al ruolo «{$role->name}».");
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
            ->with('status', "Ruolo «{$role->name}» creato correttamente.");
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
            ->with('status', "Ruolo «{$role->name}» aggiornato correttamente.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $role->delete();

        return back()->with('status', "Ruolo «{$role->name}» eliminato.");
    }
}
