<?php

namespace App\Support\CustomerRecord;

use App\Models\Customer;
use App\Models\User;

/**
 * Un modulo che ha qualcosa da mostrare nella scheda cliente. Il core ne ha
 * alcuni suoi; ogni plugin registra i propri dal provider, quindi se è spento
 * i suoi contatori ed eventi non compaiono.
 */
interface CustomerRecordSource
{
    /** Permesso necessario per vedere contatori ed eventi; null se basta vedere il cliente. */
    public function permission(): ?string;

    /** @return list<CustomerCounter> */
    public function counters(Customer $customer, User $user): array;

    /**
     * Eventi dal più recente, al massimo $limit.
     *
     * @return iterable<CustomerEvent>
     */
    public function events(Customer $customer, User $user, int $limit): iterable;
}
