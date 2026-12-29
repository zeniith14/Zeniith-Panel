<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Audit di sicurezza: ogni rotta dell'app deve essere protetta da un controllo
 * di autorizzazione o comparire nell'elenco delle eccezioni motivate qui sotto.
 * Una nuova rotta senza protezione fa fallire il test.
 */
class RouteAuthorizationAuditTest extends TestCase
{
    /** @var array<string, string> */
    private const INSTALLER_ROUTES = [
        'install.database' => 'chiusa dopo l installazione',
        'install.database.store' => 'chiusa dopo l installazione',
        'install.plugins' => 'chiusa dopo l installazione',
        'install.plugins.store' => 'chiusa dopo l installazione',
        'install.admin' => 'chiusa dopo l installazione',
        'install.admin.store' => 'chiusa dopo l installazione',
    ];

    /** Pagine del cliente che risponde a un preventivo: valgono solo col token del link. */
    private const ACCEPTANCE_ROUTES = [
        'sales.acceptance.show' => 'pubblica: token del link, scadenza e limite di richieste',
        'sales.acceptance.pdf' => 'pubblica: token del link, scadenza e limite di richieste',
        'sales.acceptance.decide' => 'pubblica: token del link, CSRF e limite di richieste',
        'communications.webhook' => 'pubblica: firma HMAC con orario e limite di richieste',
        'documents.share.show' => 'pubblica: token del link, scadenza e limite di richieste',
        'documents.share.download' => 'pubblica: token del link, password, CSRF e limite di richieste',
    ];

    /**
     * Rotte senza middleware di permesso, con il motivo per cui è corretto.
     *
     * @var array<string, string>
     */
    private const ALLOWED_WITHOUT_PERMISSION = [
        // Rotte personali dell'utente autenticato (nessun dato di altri).
        'dashboard' => 'home personale; il contenuto dipende dal ruolo',
        'profile.edit' => 'profilo personale',
        'profile.update' => 'profilo personale',
        'profile.destroy' => 'profilo personale',
        'password.update' => 'password personale',
        'password.confirm' => 'conferma password personale',
        'logout' => 'logout',
        'POST confirm-password' => 'conferma password personale (Breeze)',
        'verification.send' => 'verifica email personale (throttle)',
        'verification.confirm' => 'verifica email firmata (signed)',
        'verification.notice' => 'verifica email personale',
        'notifications.read-all' => 'notifiche personali',
        'notifications.open' => 'notifiche personali (filtrate per utente)',
        'POST api/technician/auth/login' => 'login dell app tecnici: pubblico per definizione, limitato alle credenziali',
        // Wizard di installazione: pubblico per definizione, InstallController
        // lo chiude appena esiste un root (vedi InstallControllerTest).
        ...self::INSTALLER_ROUTES,
        ...self::ACCEPTANCE_ROUTES,
        // Autorizzazione dinamica dentro il controller.
        'work-orders.update-status' => 'permesso work_orders.move_status/complete scelto in base allo stato di destinazione',
        'customer-folders.index' => 'permessi per cartella/elemento via FolderPermissionResolver',
        'customer-folders.show' => 'permessi per cartella via FolderPermissionResolver',
        'customer-folders.trash' => 'permessi per cartella via FolderPermissionResolver',
        'customer-folders.file.store' => 'permessi per cartella via FolderPermissionResolver',
        'customer-folders.folder.store' => 'permessi per cartella via FolderPermissionResolver',
        'customer-folders.rename' => 'permessi per elemento via FolderPermissionResolver',
        'customer-folders.destroy' => 'permessi per elemento via FolderPermissionResolver',
        'customer-folders.force-destroy' => 'permessi per elemento via FolderPermissionResolver',
        'customer-folders.download' => 'permessi per elemento via FolderPermissionResolver',
        'customer-folders.permissions' => 'permessi per elemento via FolderPermissionResolver',
        'customer-folders.permissions.update' => 'permessi per elemento via FolderPermissionResolver',
        'customer-folders.restore' => 'permessi per elemento via FolderPermissionResolver',
    ];

    private const PROTECTION_PREFIXES = ['permission:', 'root', 'role:', 'can:', 'guest', 'danea.token', 'voice.token', 'mobile.token'];

    /** @return list<LaravelRoute> */
    private function appRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $route) => Str::startsWith((string) $route->getActionName(), ['App\\', 'Modules\\']) || $route->getActionName() === 'Closure')
            ->reject(fn (LaravelRoute $route) => str_starts_with($route->uri(), '_') || str_starts_with($route->uri(), 'storage/') || $route->uri() === 'up')
            ->values()->all();
    }

    /** @param list<string> $middleware */
    private function hasProtection(array $middleware): bool
    {
        foreach ($middleware as $item) {
            foreach (self::PROTECTION_PREFIXES as $prefix) {
                if (str_starts_with($item, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function test_every_route_has_an_authorization_check_or_a_documented_exception(): void
    {
        $unprotected = [];
        foreach ($this->appRoutes() as $route) {
            $name = $route->getName() ?: 'POST '.$route->uri();
            if ($route->uri() === '/' || $this->hasProtection($route->gatherMiddleware())) {
                continue;
            }
            if (! array_key_exists($name, self::ALLOWED_WITHOUT_PERMISSION)) {
                $unprotected[] = implode('|', $route->methods()).' '.$route->uri().' ['.$name.']';
            }
        }

        $this->assertSame([], $unprotected, "Rotte senza controllo di autorizzazione:\n".implode("\n", $unprotected));
    }

    public function test_every_non_public_route_requires_authentication_or_a_token(): void
    {
        $exposed = [];
        foreach ($this->appRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $isPublic = $route->uri() === '/' || array_key_exists((string) $route->getName(), [...self::INSTALLER_ROUTES, ...self::ACCEPTANCE_ROUTES]) || in_array('guest', $middleware, true) || $this->hasProtection(array_filter($middleware, fn ($m) => in_array($m, ['danea.token', 'voice.token', 'mobile.token'], true)));
            $authenticated = in_array('auth', $middleware, true) || in_array('root', $middleware, true);
            if (! $isPublic && ! $authenticated && ! str_starts_with($route->uri(), 'verify-email/') && $route->getName() !== null) {
                $exposed[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }

        $this->assertSame([], $exposed, "Rotte raggiungibili senza autenticazione:\n".implode("\n", $exposed));
    }

    public function test_the_exception_list_has_no_stale_entries(): void
    {
        $names = collect($this->appRoutes())->map(fn (LaravelRoute $route) => $route->getName() ?: 'POST '.$route->uri())->all();

        $this->assertSame([], array_values(array_diff(array_keys(self::ALLOWED_WITHOUT_PERMISSION), $names)));
    }
}
