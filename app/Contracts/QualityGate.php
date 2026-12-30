<?php

namespace App\Contracts;

/**
 * I controlli qualità visti da chi lavora della merce. Il core non ne ha: li
 * registra il plugin Qualità, e chi li usa controlla con bound().
 */
interface QualityGate
{
    /** Apre i controlli previsti per un articolo su un documento. Ripeterlo non ne aggiunge altri. */
    public function open(string $reference, int $catalogItemId): void;

    /** Perché il documento non si può ancora chiudere; null se i controlli sono tutti superati. */
    public function blocking(string $reference): ?string;
}
