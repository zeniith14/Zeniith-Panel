<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * "Installato" qui significa: il database è raggiungibile, la tabella
 * users esiste (quindi le migrazioni sono state lanciate) ed esiste almeno
 * un utente root. Vale lo stato reale del database; il file segnaposto
 * (config app.installed_marker) serve solo quando il database non risponde.
 */
class InstallationStatus
{
    public static function isInstalled(): bool
    {
        try {
            $installed = Schema::hasTable('users') && User::query()->where('role', 'root')->exists();
        } catch (Throwable) {
            // Database irraggiungibile: se l'installazione era già completa il
            // wizard resta chiuso, altrimenti chiunque potrebbe rifarla.
            return self::wasInstalled();
        }

        if ($installed) {
            self::remember();
        }

        return $installed;
    }

    /** Un file sqlite cancellato è un azzeramento voluto, non un guasto. */
    private static function wasInstalled(): bool
    {
        $marker = (string) config('app.installed_marker');
        $connection = config('database.connections.'.config('database.default'));
        $sqliteRemoved = ($connection['driver'] ?? null) === 'sqlite' && ! is_file((string) $connection['database']);

        return $marker !== '' && is_file($marker) && ! $sqliteRemoved;
    }

    private static function remember(): void
    {
        $marker = (string) config('app.installed_marker');

        if ($marker !== '' && ! is_file($marker)) {
            @file_put_contents($marker, now()->toIso8601String());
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
