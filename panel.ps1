# Zeniith Panel con Docker, su Windows (su Linux e macOS: panel.sh).
#
#   .\panel.ps1 install                      sul tuo PC: http://localhost:8000
#   .\panel.ps1 install --server [indirizzo] su un server, dietro al reverse proxy
#   .\panel.ps1 update                       copia di sicurezza, poi aggiornamento
#   .\panel.ps1 backup                       solo la copia di sicurezza
#   .\panel.ps1 restore backups\<cartella>   torna a una copia
#
# Se Windows blocca gli script:
#   powershell -ExecutionPolicy Bypass -File .\panel.ps1 install
# Vedi docs/INSTALLAZIONE.md. (File in solo ASCII: serve a PowerShell 5.1.)
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

function Write-Step($Text) { Write-Host "`n== $Text" }

function Show-Usage {
    Get-Content $PSCommandPath -TotalCount 8 | ForEach-Object { $_ -replace '^# ?', '' } | Write-Host
    exit 2
}

# Ferma lo script se l'ultimo comando esterno non e' riuscito.
function Assert-Success($What) {
    if ($LASTEXITCODE -ne 0) { throw "$What non riuscito." }
}

function Invoke-Compose {
    docker compose @args
    Assert-Success "docker compose $($args[0])"
}

function Invoke-Artisan {
    docker compose exec -T app php artisan @args
    Assert-Success "php artisan $($args[0])"
}

# Nome del sistema, per l'avviso di aggiornamento nel pannello.
function Get-SystemName {
    try { [string](Get-CimInstance Win32_OperatingSystem).Caption -replace '^Microsoft ', '' }
    catch { 'Windows' }
}

# Se non riesce il pannello funziona lo stesso: manca solo l'avviso di nuova versione.
function Save-HostSystem {
    try {
        Invoke-Artisan panel:record-host --system=windows "--name=$(Get-SystemName)"
        Invoke-Artisan panel:check-updates
    } catch {
        Write-Host 'Non ho potuto registrare il sistema: l''avviso di aggiornamento non comparira''.'
    }
}

function Test-Docker {
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
        throw 'Docker non e'' installato. Guida per Windows: https://docs.docker.com/desktop/setup/install/windows-install/'
    }
    cmd /c 'docker info >nul 2>&1'
    Assert-Success 'Docker non risponde (avvia Docker Desktop): docker info'
}

function Set-EnvLine($Key, $Value) {
    $path = Join-Path $PSScriptRoot '.env'
    $lines = @([IO.File]::ReadAllLines($path) | Where-Object { $_ -notmatch "^$Key=" }) + "$Key=$Value"
    Save-Text $path $lines
}

# UTF-8 senza BOM e a capo Unix, come il resto del progetto.
function Save-Text($Path, $Lines) {
    [IO.File]::WriteAllText($Path, (($Lines -join "`n") + "`n"), (New-Object Text.UTF8Encoding($false)))
}

function Build-Panel {
    Write-Step 'Preparo i container'
    Invoke-Compose build app scheduler queue
    Invoke-Compose up -d app db db-pgsql
    Write-Step 'Scarico le librerie PHP'
    Invoke-Compose exec -T app composer install --no-interaction --no-progress
    Write-Step 'Compilo CSS e JavaScript'
    Invoke-Compose --profile build run --rm -T node
}

function Start-Panel {
    Invoke-Compose up -d app nginx db db-pgsql scheduler queue
    # nginx e i processi in sottofondo devono rileggere codice e configurazione.
    Invoke-Compose restart app nginx scheduler queue
}

function Get-DbConfig {
    $lines = @(docker compose exec -T app php artisan panel:db-config)
    Assert-Success 'La lettura del database'
    $names = 'Driver', 'Host', 'Port', 'Name', 'User', 'Password', 'SslMode'
    $config = @{}
    for ($i = 0; $i -lt $names.Count; $i++) { $config[$names[$i]] = [string]$lines[$i] }
    $config
}

# Il client del database gira in un container usa e getta con la stessa
# immagine del servizio incluso: funziona anche con un database esterno.
function Invoke-DbTool($Db, $Service, $Tool, $Folder, $Arguments) {
    $env:MYSQL_PWD = $Db.Password
    $env:PGPASSWORD = $Db.Password
    $env:PGSSLMODE = if ($Db.SslMode) { $Db.SslMode } else { 'prefer' }
    try {
        $volume = "$(Join-Path $PSScriptRoot $Folder):/backup"
        docker compose run --rm --no-deps -T -e MYSQL_PWD -e PGPASSWORD -e PGSSLMODE -v $volume --entrypoint $Tool $Service @Arguments
        Assert-Success $Tool
    } finally {
        Remove-Item Env:MYSQL_PWD, Env:PGPASSWORD, Env:PGSSLMODE -ErrorAction SilentlyContinue
    }
}

function Backup-Panel {
    $folder = "backups/$(Get-Date -Format 'yyyyMMdd-HHmmss')"
    New-Item -ItemType Directory -Force $folder | Out-Null
    Write-Step "Copia di sicurezza in $folder"

    Invoke-Compose exec -T app sh -c 'tar -czf $1/file.tar.gz .env storage/app $(ls database/database.sqlite* 2>/dev/null)' sh $folder
    if (Test-Path .git) {
        $version = git rev-parse HEAD
        if ($LASTEXITCODE -eq 0) { Save-Text (Join-Path $PSScriptRoot "$folder/versione.txt") @($version) }
    }

    $db = Get-DbConfig
    if ($db.Driver -in 'mysql', 'mariadb') {
        Invoke-DbTool $db db mysqldump $folder @("--host=$($db.Host)", "--port=$($db.Port)", "--user=$($db.User)",
            '--single-transaction', '--no-tablespaces', '--column-statistics=0', '--set-gtid-purged=OFF',
            '--result-file=/backup/database.sql', $db.Name)
    } elseif ($db.Driver -eq 'pgsql') {
        Invoke-DbTool $db db-pgsql pg_dump $folder @("--host=$($db.Host)", "--port=$($db.Port)", "--username=$($db.User)",
            "--dbname=$($db.Name)", '--schema=public', '--no-owner', '--no-privileges', '--file=/backup/database.sql')
    } elseif ($db.Driver -notin 'sqlite', 'none') {
        throw "Database '$($db.Driver)' non previsto: fai la copia a mano."
    }

    if ($db.Driver -in 'mysql', 'mariadb', 'pgsql') {
        $dump = Get-Item "$folder/database.sql" -ErrorAction SilentlyContinue
        if (-not $dump -or $dump.Length -eq 0) { throw 'La copia del database e'' vuota.' }
    }
    Write-Step "Copia completata: $folder"
}

function Install-Panel($Options) {
    $server = $false
    $url = $null
    if ($Options.Count -gt 0) {
        if ($Options[0] -ne '--server') { Show-Usage }
        $server = $true
        if ($Options.Count -gt 1) { $url = $Options[1] }
    }

    if (-not (Test-Path .env)) {
        Copy-Item .env.example .env
        if ($server) {
            Set-EnvLine APP_ENV production
            Set-EnvLine NPM_ADMIN_BIND 127.0.0.1
            if ($url) { Set-EnvLine APP_URL $url }
        }
    }

    if (-not (Test-Path docker-compose.override.yml)) {
        if ($server) {
            # Solo dal server stesso: ci si arriva con un tunnel SSH per il wizard.
            Save-Text (Join-Path $PSScriptRoot 'docker-compose.override.yml') @(
                'services:', '    nginx:', '        ports:', '            - "127.0.0.1:8000:80"')
        } else {
            Copy-Item docker-compose.override.example.yml docker-compose.override.yml
        }
    }

    Build-Panel
    Start-Panel
    if ($server) { Invoke-Compose up -d proxy }
    Save-HostSystem

    Write-Step 'Pronto'
    if ($server) {
        Write-Host 'Dal tuo PC apri un tunnel (ssh -L 8000:localhost:8000 utente@server),'
        Write-Host 'vai su http://localhost:8000 e completa il wizard PRIMA di puntare il dominio.'
        Write-Host 'Poi configura il dominio come spiegato in docs/INSTALLAZIONE.md.'
    } else {
        Write-Host 'Apri http://localhost:8000 e segui il wizard.'
    }
}

function Update-Panel($Options) {
    $pull = $true
    $resume = $false
    foreach ($option in $Options) {
        if ($option -eq '--no-pull') { $pull = $false }
        elseif ($option -eq '--resume') { $resume = $true }
        else { Show-Usage }
    }
    if (-not (Test-Path .env)) { throw 'Il pannello non e'' installato: usa .\panel.ps1 install' }

    try {
        if (-not $resume) {
            Invoke-Compose up -d app db db-pgsql
            Invoke-Artisan down --retry=60
            Invoke-Compose stop scheduler queue
            Backup-Panel

            if ($pull -and (Test-Path .git)) {
                Write-Step 'Scarico la nuova versione'
                git pull --ff-only
                if ($LASTEXITCODE -ne 0) {
                    Invoke-Artisan up
                    Start-Panel
                    Write-Host 'git pull non riuscito: non ho cambiato niente, il pannello e'' di nuovo acceso.'
                    exit 1
                }
                # Riparte con lo script appena scaricato.
                powershell -NoProfile -ExecutionPolicy Bypass -File $PSCommandPath update --resume
                exit $LASTEXITCODE
            }
        }

        Build-Panel
        Invoke-Artisan config:clear
        Invoke-Artisan route:clear
        Invoke-Artisan view:clear
        if ((Get-DbConfig).Driver -ne 'none') {
            Write-Step 'Aggiorno le tabelle'
            Invoke-Artisan migrate --force
            Invoke-Artisan db:seed --class=PermissionSeeder --force
        }
        Start-Panel
        Invoke-Artisan up
        Save-HostSystem
        Write-Step 'Aggiornamento completato'
    } catch {
        Write-Host "`nAggiornamento interrotto: il pannello e' in manutenzione. Vedi docs/INSTALLAZIONE.md, ""Se qualcosa va storto""."
        throw
    }
}

function Restore-Panel($Folder) {
    $Folder = ([string]$Folder).Replace('\', '/') -replace '^\./', '' -replace '/$', ''
    if ($Folder -notlike 'backups/*' -or -not (Test-Path "$Folder/file.tar.gz")) {
        throw 'Indica una cartella di copia, es. backups\20260101-120000'
    }

    Write-Host "Database e file caricati torneranno a quelli di $Folder."
    Write-Host 'Tutto quello inserito dopo andra'' perso.'
    if ((Read-Host 'Scrivi si per continuare') -ne 'si') { throw 'Annullato.' }

    Invoke-Compose up -d app db db-pgsql
    Invoke-Artisan down --retry=60
    Invoke-Compose stop scheduler queue

    Write-Step 'Ripristino i file'
    Invoke-Compose exec -T app sh -c 'rm -f database/database.sqlite-wal database/database.sqlite-shm; tar -xzf $1/file.tar.gz' sh $Folder
    Invoke-Artisan config:clear

    $db = Get-DbConfig
    if (Test-Path "$Folder/database.sql") {
        Write-Step 'Ripristino il database'
        if ($db.Driver -in 'mysql', 'mariadb') {
            $name = '`' + $db.Name + '`'
            Invoke-DbTool $db db mysql $Folder @("--host=$($db.Host)", "--port=$($db.Port)", "--user=$($db.User)",
                "--execute=DROP DATABASE IF EXISTS $name; CREATE DATABASE $name; USE $name; SOURCE /backup/database.sql;")
        } elseif ($db.Driver -eq 'pgsql') {
            Invoke-DbTool $db db-pgsql psql $Folder @("--host=$($db.Host)", "--port=$($db.Port)", "--username=$($db.User)",
                "--dbname=$($db.Name)", '--quiet', '--set=ON_ERROR_STOP=1', '--single-transaction',
                '--command=DROP SCHEMA IF EXISTS public CASCADE', '--file=/backup/database.sql')
        }
    }

    Start-Panel
    Invoke-Artisan up
    Save-HostSystem
    Write-Step 'Ripristino completato'
    if (Test-Path "$Folder/versione.txt") {
        Write-Host "La copia e' stata fatta con la versione $(Get-Content "$Folder/versione.txt")."
        Write-Host 'Se stai annullando un aggiornamento: git checkout <quella versione>, poi .\panel.ps1 update --no-pull'
    }
}

$command = if ($args.Count -gt 0) { $args[0] } else { '' }
$options = @($args | Select-Object -Skip 1)
if ($command -notin 'install', 'update', 'backup', 'restore') { Show-Usage }

Write-Step "Sistema: $(Get-SystemName)"
Test-Docker
switch ($command) {
    'install' { Install-Panel $options }
    'update' { Update-Panel $options }
    'backup' { Invoke-Compose up -d app db db-pgsql; Backup-Panel }
    'restore' { Restore-Panel $(if ($options.Count -gt 0) { $options[0] }) }
}
