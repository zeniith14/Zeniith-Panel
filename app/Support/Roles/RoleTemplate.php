<?php

namespace App\Support\Roles;

/**
 * Un ruolo pronto: nome, a cosa serve e i permessi disponibili con i plugin
 * accesi in questo momento.
 */
final readonly class RoleTemplate
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public array $permissions,
    ) {}
}
