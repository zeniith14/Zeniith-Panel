<?php

namespace App\Contracts;

use Carbon\CarbonInterface;

/**
 * Fatti da registrare in contabilità (fatture emesse, incassi...). Si registra
 * con il tag AccountingSource::class; la contabilità li legge senza conoscere il
 * modulo. 'key' è stabile e univoca: la stessa non si registra due volte. Gli
 * importi hanno il segno (una nota di credito è negativa).
 */
interface AccountingSource
{
    /**
     * @return list<array{key: string, type: 'sale'|'receipt', date: CarbonInterface, reference: string, partner: string, net: string, tax: string, gross: string, cash?: bool}>
     */
    public function movements(CarbonInterface $from, CarbonInterface $to): array;
}
