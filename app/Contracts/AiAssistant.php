<?php

namespace App\Contracts;

use App\Exceptions\AiUnavailable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * L'intelligenza artificiale vista dal core. La registra il plugin IA: se è
 * spento l'interfaccia non è legata a nulla e chi la usa deve prevederlo.
 */
interface AiAssistant
{
    /** Vero quando un amministratore ha configurato un modello utilizzabile. */
    public function isReady(): bool;

    /**
     * Chiede un testo al modello configurato. Il risultato è sempre una
     * proposta da rileggere: chi chiama non deve inviarlo né salvarlo da sé.
     *
     * @param  string  $instructions  Cosa deve fare il modello.
     * @param  string  $material  Testo su cui lavorare, anche scritto da estranei.
     * @param  string  $feature  Nome breve della funzione, per il registro delle richieste.
     *
     * @throws AiUnavailable
     */
    public function write(string $instructions, string $material, string $feature, User $user, ?Model $record = null): string;
}
