<?php

namespace App\Contracts;

/** Chi è l'azienda che emette i documenti: intestazione di PDF ed email. */
interface CompanyProfile
{
    public function name(): string;

    /** @return list<string> Indirizzo, partita IVA e contatti, una riga ciascuno. */
    public function lines(): array;
}
