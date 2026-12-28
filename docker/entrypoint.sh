#!/bin/sh
# I bind mount da Windows/WSL spesso creano storage/, bootstrap/cache e il
# file database/database.sqlite con permessi troppo stretti (scrivibili solo
# dall'utente host), mentre PHP-FPM qui dentro gira come www-data: senza
# questo aggiustamento ogni installazione locale su Docker Desktop per
# Windows fallirebbe con "readonly database" / "permission denied" al primo
# avvio. Il container parte come root (nessun USER nel Dockerfile), quindi
# può allargare i permessi prima di passare la mano a PHP-FPM.
set -e

# Il log va creato qui: se lo crea per primo un container che gira come root
# (coda, scheduler), PHP-FPM poi non riesce a scriverci.
mkdir -p storage/logs
touch storage/logs/laravel.log

# Il wizard /install salva la configurazione in .env: serve la scrittura al
# solo gruppo di PHP-FPM, non a tutti, perché contiene password.
if [ -f .env ]; then
    chgrp www-data .env 2>/dev/null || true
    chmod g+rw .env 2>/dev/null || true
fi

for path in storage bootstrap/cache database database/database.sqlite; do
    if [ -e "$path" ]; then
        chmod -R ugo+rwX "$path" 2>/dev/null || true
    fi
done

exec "$@"
