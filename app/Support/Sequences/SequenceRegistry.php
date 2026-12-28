<?php

namespace App\Support\Sequences;

use InvalidArgumentException;

/** Le numerazioni disponibili: quelle del core e quelle dei plugin attivi. */
final class SequenceRegistry
{
    /** @var array<string, SequenceDefinition> */
    private array $definitions = [];

    public function register(SequenceDefinition $definition): void
    {
        $this->definitions[$definition->key] = $definition;
    }

    /** @return array<string, SequenceDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    public function get(string $key): SequenceDefinition
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("Numerazione sconosciuta: {$key}.");
    }
}
