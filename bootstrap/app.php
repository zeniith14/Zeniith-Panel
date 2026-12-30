<?php

use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\DemoMode;
use App\Http\Middleware\DropArrayFilters;
use App\Http\Middleware\EnsureAppIsInstalled;
use App\Http\Middleware\EnsureUserIsRoot;
use App\Http\Middleware\VerifyVoiceAiToken;
use App\Support\EnvFileWriter;
use App\Support\Plugins\PluginPackageManifest;
use App\Support\Plugins\PluginRepository;
use App\Support\Plugins\PluginState;
use App\Support\SensitiveInput;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'voice.token' => VerifyVoiceAiToken::class,
            'root' => EnsureUserIsRoot::class,
            'mobile.token' => AuthenticateMobileToken::class,
            'permission' => PermissionMiddleware::class,
        ]);

        // Il gestionale gira dietro un reverse proxy nel homelab (Nginx
        // Proxy Manager, Traefik o simili, davanti alla VM Docker): senza
        // questo, Laravel ignora gli header X-Forwarded-* e genera link
        // http:// anche quando fuori è https://, oltre a vedere l'IP del
        // proxy invece di quello vero del client. Fidato solo dagli intervalli
        // di IP privati (copre qualunque proxy nella rete Docker/LAN del
        // homelab) - non "*", che fiderebbe di chiunque se la VM avesse mai
        // un IP pubblico diretto.
        // Solo IP e protocollo: X-Forwarded-Host lo può scrivere chiunque e i
        // proxy lo lasciano passare, finendo nei link spediti per email.
        $middleware->trustProxies(at: [
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ], headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->append(DemoMode::class);
        $middleware->append(DropArrayFilters::class);

        // Finché l'app non è installata (database configurato + root
        // creato), qualunque richiesta web viene rediretta al wizard di
        // installazione - vedi EnsureAppIsInstalled e InstallController.
        $middleware->web(append: [
            EnsureAppIsInstalled::class,
        ]);

        // Prima dell'autenticazione, altrimenti una pagina protetta passa da
        // /login invece di andare subito al wizard.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureAppIsInstalled::class,
        );
    })
    ->booted(function (): void {
        // Prima del wizard di installazione, la richiesta ha comunque
        // bisogno di una APP_KEY valida (EncryptCookies/sessione la usano
        // già su QUALSIASI pagina, wizard incluso). Se manca - caso tipico:
        // .env copiato da .env.example ma "php artisan key:generate" mai
        // lanciato - la generiamo qui al volo, sia nel file (per le
        // richieste future) sia in config() (perché questa stessa
        // richiesta la usi subito, senza riavviare nulla).
        if (is_file(base_path('.env')) && blank(config('app.key'))) {
            $key = 'base64:'.base64_encode(random_bytes(32));
            EnvFileWriter::set(['APP_KEY' => $key]);
            config(['app.key' => $key]);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Con APP_DEBUG=true la pagina di errore mostra i dati del modulo:
        // password e token vanno oscurati prima che venga costruita.
        $exceptions->dontFlash(['db_password']);
        $exceptions->render(function (Throwable $e, Request $request): void {
            if (config('app.debug') && ! $e instanceof ValidationException) {
                SensitiveInput::mask($request);
            }
        });
    })->create();

// I plugin spenti non vengono caricati: va deciso qui, prima che Laravel
// registri i provider dei pacchetti.
$app->singleton(PluginState::class, fn (Application $app): PluginState => PluginState::forStorage($app->storagePath()));
$app->singleton(PackageManifest::class, fn (Application $app): PluginPackageManifest => new PluginPackageManifest(
    new Filesystem, $app->basePath(), $app->getCachedPackagesPath(), $app->make(PluginState::class),
));
$app->singleton(PluginRepository::class, fn (Application $app): PluginRepository => new PluginRepository(
    $app->make(PackageManifest::class)->pluginPaths(), $app->make(PluginState::class),
));

return $app;
