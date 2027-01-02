#!/bin/sh
# Zeniith Panel con Docker, su Linux e macOS (su Windows: panel.ps1).
#
#   sh panel.sh install                      sul tuo PC: http://localhost:8000
#   sh panel.sh install --server [indirizzo] su un server, dietro al reverse proxy
#   sh panel.sh update                       copia di sicurezza, poi aggiornamento
#   sh panel.sh backup                       solo la copia di sicurezza
#   sh panel.sh restore backups/<cartella>   torna a una copia
#
# Vedi docs/INSTALLAZIONE.md.
set -eu

say() { printf '\n== %s\n' "$*"; }
die() { printf 'Errore: %s\n' "$*" >&2; exit 1; }

dc() { docker compose "$@"; }
artisan() { dc exec -T app php artisan "$@"; }

usage() {
    sed -n '2,10p' "$0" | sed 's/^# \{0,1\}//'
    exit 2
}

# Riconosce il sistema: serve per i consigli qui sotto e per l'avviso di
# aggiornamento nel pannello.
detect_system() {
    os_family=linux
    os_name=Linux
    os_id=
    os_like=
    if [ "$(uname -s)" = Darwin ]; then
        os_family=macos
        os_name="macOS $(sw_vers -productVersion 2>/dev/null || true)"
    elif [ -r /etc/os-release ]; then
        os_id=$(. /etc/os-release && printf '%s' "${ID:-}")
        os_like=$(. /etc/os-release && printf '%s' "${ID_LIKE:-}")
        os_name=$(. /etc/os-release && printf '%s' "${PRETTY_NAME:-Linux}")
    fi
}

docker_help() {
    case "$os_family:$os_id:$os_like" in
        macos:*) echo "https://docs.docker.com/desktop/setup/install/mac-install/" ;;
        *:ubuntu:* | *:*:*ubuntu*) echo "https://docs.docker.com/engine/install/ubuntu/" ;;
        *:debian:* | *:raspbian:* | *:*:*debian*) echo "https://docs.docker.com/engine/install/debian/" ;;
        *:fedora:*) echo "https://docs.docker.com/engine/install/fedora/" ;;
        *:rhel:* | *:centos:* | *:*:*rhel*) echo "https://docs.docker.com/engine/install/rhel/" ;;
        *) echo "https://docs.docker.com/engine/install/" ;;
    esac
}

check_docker() {
    command -v docker >/dev/null 2>&1 || die "Docker non e' installato. Guida per $os_name: $(docker_help)"
    dc version >/dev/null 2>&1 || die "Manca Docker Compose. Guida per $os_name: $(docker_help)"
    if ! docker info >/dev/null 2>&1; then
        [ "$os_family" = macos ] && die "Docker non risponde: avvia Docker Desktop."
        die "Docker non risponde. Avvialo (sudo systemctl start docker); se e' un problema di permessi, rilancia con sudo o aggiungi il tuo utente al gruppo docker (sudo usermod -aG docker $(id -un), poi esci e rientra)."
    fi
}

# Se non riesce il pannello funziona lo stesso: manca solo l'avviso di nuova versione.
record_host() {
    artisan panel:record-host --system="$os_family" --name="$os_name" || true
    artisan panel:check-updates || true
}

set_env() {
    # Riscrive una riga di .env, o la aggiunge se manca.
    grep -v "^$1=" .env >.env.tmp || true
    printf '%s=%s\n' "$1" "$2" >>.env.tmp
    cat .env.tmp >.env
    rm -f .env.tmp
}

build() {
    say "Preparo i container"
    dc build app scheduler queue
    dc up -d app db db-pgsql
    say "Scarico le librerie PHP"
    dc exec -T app composer install --no-interaction --no-progress
    say "Compilo CSS e JavaScript"
    dc --profile build run --rm -T node
}

start() {
    dc up -d app nginx db db-pgsql scheduler queue
    # nginx e i processi in sottofondo devono rileggere codice e configurazione.
    dc restart app nginx scheduler queue
}

read_db_config() {
    config=$(artisan panel:db-config | tr -d '\r')
    line() { printf '%s\n' "$config" | sed -n "$1p"; }
    db_driver=$(line 1)
    db_host=$(line 2)
    db_port=$(line 3)
    db_name=$(line 4)
    db_user=$(line 5)
    db_password=$(line 6)
    db_sslmode=$(line 7)
}

# Il client del database gira in un container usa e getta con la stessa
# immagine del servizio incluso: funziona anche con un database esterno.
db_tool() {
    service=$1
    tool=$2
    folder=$3
    shift 3
    MYSQL_PWD=$db_password PGPASSWORD=$db_password PGSSLMODE=${db_sslmode:-prefer} \
        dc run --rm --no-deps -T -e MYSQL_PWD -e PGPASSWORD -e PGSSLMODE \
        -v "$PWD/$folder:/backup" --entrypoint "$tool" "$service" "$@"
}

backup() {
    stamp=$(date +%Y%m%d-%H%M%S)
    target="backups/$stamp"
    mkdir -p "$target"
    chmod 700 backups
    say "Copia di sicurezza in $target"

    dc exec -T app sh -c 'tar -czf "$1/file.tar.gz" .env storage/app $(ls database/database.sqlite* 2>/dev/null)' sh "$target"
    git rev-parse HEAD >"$target/versione.txt" 2>/dev/null || true

    read_db_config
    case "$db_driver" in
        mysql | mariadb)
            db_tool db mysqldump "$target" --host="$db_host" --port="$db_port" --user="$db_user" \
                --single-transaction --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF \
                --result-file=/backup/database.sql "$db_name"
            ;;
        pgsql)
            db_tool db-pgsql pg_dump "$target" --host="$db_host" --port="$db_port" --username="$db_user" \
                --dbname="$db_name" --schema=public --no-owner --no-privileges --file=/backup/database.sql
            ;;
        sqlite | none) ;;
        *) die "Database '$db_driver' non previsto: fai la copia a mano." ;;
    esac

    case "$db_driver" in
        mysql | mariadb | pgsql) [ -s "$target/database.sql" ] || die "La copia del database e' vuota." ;;
    esac
    say "Copia completata: $target"
}

cmd_install() {
    server=0
    url=
    if [ "${1:-}" = "--server" ]; then
        server=1
        url=${2:-}
    elif [ -n "${1:-}" ]; then
        usage
    fi

    if [ ! -f .env ]; then
        cp .env.example .env
        if [ "$server" = 1 ]; then
            set_env APP_ENV production
            set_env NPM_ADMIN_BIND 127.0.0.1
            [ -z "$url" ] || set_env APP_URL "$url"
        fi
    fi

    if [ ! -f docker-compose.override.yml ]; then
        if [ "$server" = 1 ]; then
            # Solo dal server stesso: ci si arriva con un tunnel SSH per il wizard.
            printf 'services:\n    nginx:\n        ports:\n            - "127.0.0.1:8000:80"\n' >docker-compose.override.yml
        else
            cp docker-compose.override.example.yml docker-compose.override.yml
        fi
    fi

    build
    start
    [ "$server" = 0 ] || dc up -d proxy
    record_host

    say "Pronto"
    if [ "$server" = 1 ]; then
        echo "Dal tuo PC apri un tunnel (ssh -L 8000:localhost:8000 utente@server),"
        echo "vai su http://localhost:8000 e completa il wizard PRIMA di puntare il dominio."
        echo "Poi configura il dominio come spiegato in docs/INSTALLAZIONE.md."
    else
        echo "Apri http://localhost:8000 e segui il wizard."
    fi
}

cmd_update() {
    pull=1
    resume=0
    for option in "$@"; do
        case "$option" in
            --no-pull) pull=0 ;;
            --resume) resume=1 ;;
            *) usage ;;
        esac
    done
    [ -f .env ] || die "Il pannello non e' installato: usa 'sh panel.sh install'."

    if [ "$resume" = 0 ]; then
        trap 'printf "\nAggiornamento interrotto: il pannello e'\'' in manutenzione. Vedi docs/INSTALLAZIONE.md, \"Se qualcosa va storto\".\n" >&2' EXIT
        dc up -d app db db-pgsql
        artisan down --retry=60
        dc stop scheduler queue
        backup

        if [ "$pull" = 1 ] && [ -d .git ]; then
            say "Scarico la nuova versione"
            if ! git pull --ff-only; then
                artisan up
                start
                trap - EXIT
                die "git pull non riuscito: non ho cambiato niente, il pannello e' di nuovo acceso."
            fi
            # Riparte con lo script appena scaricato.
            trap - EXIT
            exec sh "$0" update --resume
        fi
    fi

    trap 'printf "\nAggiornamento interrotto: il pannello e'\'' in manutenzione. Vedi docs/INSTALLAZIONE.md, \"Se qualcosa va storto\".\n" >&2' EXIT
    build
    artisan config:clear
    artisan route:clear
    artisan view:clear
    read_db_config
    if [ "$db_driver" != none ]; then
        say "Aggiorno le tabelle"
        artisan migrate --force
        artisan db:seed --class=PermissionSeeder --force
    fi
    start
    artisan up
    trap - EXIT
    record_host
    say "Aggiornamento completato"
}

cmd_restore() {
    folder=${1:-}
    folder=${folder%/}
    [ -n "$folder" ] && [ -f "$folder/file.tar.gz" ] || die "Indica una cartella di copia, es. backups/20260101-120000"
    case "$folder" in
        backups/*) ;;
        *) die "La copia deve stare dentro backups/." ;;
    esac

    echo "Database e file caricati torneranno a quelli di $folder."
    echo "Tutto quello inserito dopo andra' perso."
    printf 'Scrivi si per continuare: '
    read -r answer
    [ "$answer" = si ] || die "Annullato."

    dc up -d app db db-pgsql
    artisan down --retry=60
    dc stop scheduler queue

    say "Ripristino i file"
    dc exec -T app sh -c 'rm -f database/database.sqlite-wal database/database.sqlite-shm && tar -xzf "$1/file.tar.gz"' sh "$folder"
    artisan config:clear

    read_db_config
    if [ -f "$folder/database.sql" ]; then
        say "Ripristino il database"
        case "$db_driver" in
            mysql | mariadb)
                db_tool db mysql "$folder" --host="$db_host" --port="$db_port" --user="$db_user" \
                    --execute="DROP DATABASE IF EXISTS \`$db_name\`; CREATE DATABASE \`$db_name\`; USE \`$db_name\`; SOURCE /backup/database.sql;"
                ;;
            pgsql)
                db_tool db-pgsql psql "$folder" --host="$db_host" --port="$db_port" --username="$db_user" \
                    --dbname="$db_name" --quiet --set=ON_ERROR_STOP=1 --single-transaction \
                    --command="DROP SCHEMA IF EXISTS public CASCADE" --file=/backup/database.sql
                ;;
        esac
    fi

    start
    artisan up
    record_host
    say "Ripristino completato"
    if [ -s "$folder/versione.txt" ]; then
        echo "La copia e' stata fatta con la versione $(cat "$folder/versione.txt")."
        echo "Se stai annullando un aggiornamento: git checkout <quella versione>, poi 'sh panel.sh update --no-pull'."
    fi
}

# Tutto dentro funzioni: git pull puo' riscrivere questo file mentre gira.
main() {
    cd "$(dirname "$0")"
    command=${1:-}
    [ $# -eq 0 ] || shift

    # Niente "a && b": dentro una catena cosi' "set -e" smette di fermare lo script.
    case "$command" in
        install | update | backup | restore)
            detect_system
            say "Sistema: $os_name"
            check_docker
            ;;
        *) usage ;;
    esac
    case "$command" in
        install) cmd_install "$@" ;;
        update) cmd_update "$@" ;;
        backup)
            dc up -d app db db-pgsql
            backup
            ;;
        restore) cmd_restore "$@" ;;
    esac
    exit 0
}

main "$@"
