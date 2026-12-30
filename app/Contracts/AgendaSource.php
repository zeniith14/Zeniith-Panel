<?php

namespace App\Contracts;

use Carbon\CarbonInterface;

/**
 * Impegni che un modulo mette in agenda alle persone (es. appuntamenti). Si
 * registra con il tag AgendaSource::class; chi pianifica li legge senza
 * conoscere il modulo. 'absence' segna chi quel giorno non c'è (ferie): non
 * conta come ore impegnate e non si può prenotare. 'all_day' non ha orario. Gli orari sono "da orologio", come negli ordini di lavoro.
 */
interface AgendaSource
{
    /**
     * @param  list<int>  $userIds
     * @return list<array{user_id: int, starts_at: CarbonInterface, ends_at: CarbonInterface, label: string, url: string|null, absence?: bool, all_day?: bool}>
     */
    public function entries(array $userIds, CarbonInterface $from, CarbonInterface $to): array;
}
