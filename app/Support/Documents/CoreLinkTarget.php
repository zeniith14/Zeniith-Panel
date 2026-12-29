<?php

namespace App\Support\Documents;

use App\Contracts\DocumentLinkTarget;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Un collegamento verso un modello che ha un codice visibile. */
final class CoreLinkTarget implements DocumentLinkTarget
{
    /**
     * @param  Closure(): Builder<Model>  $query
     * @param  Closure(Model): array{title: string, url: string|null, customer_id: int|null}  $describe
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $column,
        private readonly Closure $query,
        private readonly Closure $describe,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function find(string $code): ?int
    {
        return ($this->query)()->where($this->column, trim($code))->value('id');
    }

    public function describe(int $id): ?array
    {
        $record = ($this->query)()->find($id);

        return $record === null ? null : ($this->describe)($record);
    }
}
