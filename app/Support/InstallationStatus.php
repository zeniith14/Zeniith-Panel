<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * "Installato" qui significa: il database è raggiungibile, la tabella
 * users esiste (quindi le migrazioni sono state lanciate) ed esiste almeno
 * un utente root. Deliberatamente NON usiamo un flag separato (un file
 * .installed o una riga in .env): controllare direttamente lo stato reale
 * del database è più robusto, non può disallinearsi da quello che è
 * davvero successo.
 */
class InstallationStatus
{
    public static function isInstalled(): bool
    {
        if (! self::isDatabaseReady()) {
            return false;
        }

        try {
            return User::query()->where('role', 'root')->exists();
        } catch (Throwable) {
            return false;
        }
    }

    public static function isDatabaseReady(): bool
    {
        try {
            return Schema::hasTable('users');
        } catch (Throwable) {
            return false;
        }
    }
}
