<?php

namespace App\Support\Roles;

use App\Support\PermissionCatalog;
use App\Support\Plugins\Plugin;
use App\Support\Plugins\PluginRepository;
use Illuminate\Support\Collection;

/**
 * Ruoli pronti per mestiere. Qui ci sono nomi, descrizioni e permessi del
 * core; ogni plugin aggiunge i propri nel suo plugin.json, alla voce "roles".
 * Sono solo modelli di partenza: il ruolo creato si modifica come gli altri.
 */
class RoleTemplates
{
    private const CORE = [
        'venditore' => [
            'name' => 'Venditore',
            'description' => 'Clienti, preventivi e catalogo, senza eliminare.',
            'permissions' => ['clients.view', 'clients.create', 'clients.edit', 'clients.notes', 'documents.view', 'documents.create', 'catalog.view'],
        ],
        'responsabile_vendite' => [
            'name' => 'Responsabile vendite',
            'description' => 'Come il venditore, più listini, annullamenti e analisi.',
            'permissions' => ['clients.view', 'clients.create', 'clients.edit', 'clients.notes', 'documents.view', 'documents.create', 'documents.void', 'documents.organize', 'documents.share', 'catalog.view'],
        ],
        'marketing' => [
            'name' => 'Marketing',
            'description' => 'Contatti, note e messaggi.',
            'permissions' => ['clients.view', 'clients.notes', 'documents.view'],
        ],
        'amministrazione' => [
            'name' => 'Amministrazione',
            'description' => 'Fatture, pagamenti, abbonamenti e aliquote IVA.',
            'permissions' => ['clients.view', 'clients.create', 'clients.edit', 'documents.view', 'documents.create', 'documents.organize', 'catalog.view', 'tax_rates.edit'],
        ],
        'magazzino' => [
            'name' => 'Magazzino e acquisti',
            'description' => 'Catalogo, scorte e apparati.',
            'permissions' => ['clients.view', 'documents.view', 'documents.create', 'catalog.view', 'catalog.create', 'catalog.edit', 'assets.view'],
        ],
        'assistenza' => [
            'name' => 'Assistenza',
            'description' => 'Ticket, comunicazioni e apertura degli interventi.',
            'permissions' => ['clients.view', 'clients.notes', 'documents.view', 'work_orders.view', 'work_orders.assign', 'diagnostics.view', 'map.view', 'alerts.view'],
        ],
        'tecnico' => [
            'name' => 'Tecnico',
            'description' => 'Gli interventi assegnati e i relativi rapporti.',
            'permissions' => ['clients.view', 'work_orders.view', 'work_orders.move_status', 'work_orders.complete', 'intervention_reports.create', 'assets.view', 'diagnostics.view', 'map.view'],
        ],
        'capo_progetto' => [
            'name' => 'Capo progetto',
            'description' => 'Progetti e pianificazione degli interventi.',
            'permissions' => ['clients.view', 'clients.notes', 'documents.view', 'documents.create', 'documents.organize', 'catalog.view', 'work_orders.view', 'work_orders.assign', 'work_orders.move_status'],
        ],
    ];

    public function __construct(private readonly PluginRepository $plugins) {}

    /**
     * @return Collection<string, RoleTemplate>
     */
    public function all(): Collection
    {
        $available = PermissionCatalog::allPermissionNames();
        $enabled = $this->plugins->enabled();

        return collect(self::CORE)->map(function (array $template, string $key) use ($available, $enabled): RoleTemplate {
            $fromPlugins = $enabled->flatMap(fn (Plugin $plugin): array => $plugin->roles[$key] ?? []);

            return new RoleTemplate(
                key: $key,
                name: $template['name'],
                description: $template['description'],
                permissions: collect($template['permissions'])->merge($fromPlugins)->intersect($available)->unique()->values()->all(),
            );
        });
    }
}
