<?php

namespace App\Support\Documents;

use App\Contracts\DocumentLinkTarget;

final class DocumentLinkRegistry
{
    /** @var array<string, DocumentLinkTarget> */
    private array $targets = [];

    public function register(DocumentLinkTarget $target): void
    {
        $this->targets[$target->key()] = $target;
    }

    /** @return array<string, DocumentLinkTarget> */
    public function all(): array
    {
        return $this->targets;
    }

    public function get(string $key): ?DocumentLinkTarget
    {
        return $this->targets[$key] ?? null;
    }
}
