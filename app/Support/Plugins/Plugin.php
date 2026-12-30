<?php

namespace App\Support\Plugins;

/**
 * Un plugin installato con Composer, descritto dal suo plugin.json.
 */
final readonly class Plugin
{
    /**
     * @param  list<string>  $requires  Pacchetti di altri plugin senza i quali questo non funziona.
     * @param  list<string>  $namespaces
     * @param  array<string, array{label: string, actions: array<string, string>}>  $permissions
     * @param  list<array{label: string, route: string, icon?: string, active?: string, permission?: string, group?: string, rootOnly?: bool}>  $menu
     * @param  list<string>  $databases  Motori ammessi, solo per chi si sceglie nel passo del database.
     * @param  array<string, list<string>>  $roles  Permessi da aggiungere ai ruoli pronti, per chiave del ruolo.
     * @param  ?string  $area  Area del menu laterale in cui finiscono le sue voci (vedi App\Support\Navigation\MenuAreas).
     */
    public function __construct(
        public string $package,
        public string $path,
        public string $name,
        public string $description,
        public string $icon,
        public bool $isDefault,
        public array $requires,
        public array $namespaces,
        public array $permissions,
        public array $menu,
        public array $databases = [],
        public array $roles = [],
        public ?string $area = null,
    ) {}

    /**
     * Vero per i collegamenti a un altro programma che lavorano solo su un
     * database locale: si scelgono insieme al database, non tra i plugin.
     */
    public function isChosenWithDatabase(): bool
    {
        return $this->databases !== [];
    }

    public function migrationsPath(): string
    {
        return $this->path.'/database/migrations';
    }

    public function owns(string $class): bool
    {
        foreach ($this->namespaces as $namespace) {
            if (str_starts_with(ltrim($class, '\\'), $namespace)) {
                return true;
            }
        }

        return false;
    }
}
