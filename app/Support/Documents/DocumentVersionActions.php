<?php

namespace App\Support\Documents;

/**
 * Viste che i plugin aggiungono accanto a ogni versione di un documento.
 * Ricevono $document e $version.
 */
final class DocumentVersionActions
{
    /** @var array<string, true> */
    private array $views = [];

    public function register(string $view): void
    {
        $this->views[$view] = true;
    }

    /** @return list<string> */
    public function views(): array
    {
        return array_keys($this->views);
    }
}
