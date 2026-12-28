<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspNetwork\Http\Requests\SaveFreeRadiusServerRequest;
use Modules\IspNetwork\Http\Requests\TestFreeRadiusConnectionRequest;
use Modules\IspNetwork\Models\FreeRadiusServer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class FreeRadiusSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $editServer = null;

        if ($request->filled('edit')) {
            $editServer = FreeRadiusServer::find($request->integer('edit'));
        }

        return view('isp-network::settings.freeradius', [
            'servers' => FreeRadiusServer::orderBy('id')->get(),
            'editServer' => $editServer,
            'nextName' => $this->nextDefaultName(),
        ]);
    }

    public function save(SaveFreeRadiusServerRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $serverId = $data['server_id'] ?? null;

        if ($serverId) {
            $server = FreeRadiusServer::findOrFail($serverId);

            $payload = [
                'name' => trim($data['name']),
                'enabled' => $request->boolean('enabled'),
                'host' => $this->nullableString($data['host'] ?? null),
                'port' => (int) ($data['port'] ?: 3306),
                'database' => $this->nullableString($data['database'] ?? null),
                'username' => $this->nullableString($data['username'] ?? null),
            ];

            if (filled($data['password'] ?? null)) {
                $payload['password'] = $data['password'];
            }

            $server->update($payload);

            return redirect()
                ->route('settings.freeradius')
                ->with('success', 'Configurazione FreeRADIUS modificata.');
        }

        FreeRadiusServer::create([
            'name' => $this->nextDefaultName(),
            'enabled' => $request->boolean('enabled'),
            'host' => $this->nullableString($data['host'] ?? null),
            'port' => (int) ($data['port'] ?: 3306),
            'database' => $this->nullableString($data['database'] ?? null),
            'username' => $this->nullableString($data['username'] ?? null),
            'password' => filled($data['password'] ?? null)
                ? $data['password']
                : null,
        ]);

        return redirect()
            ->route('settings.freeradius')
            ->with('success', 'Nuovo FreeRADIUS salvato.');
    }

    public function test(TestFreeRadiusConnectionRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $password = $data['password'] ?? '';

        if ($password === '' && ! empty($data['server_id'])) {
            $server = FreeRadiusServer::find($data['server_id']);

            if ($server) {
                $password = (string) ($server->password ?? '');
            }
        }

        if ($password === '') {
            return back()
                ->withInput()
                ->with('test_error', 'Inserisci la password per eseguire il test.');
        }

        $connection = 'freeradius_test';

        config([
            'database.connections.'.$connection => [
                'driver' => 'mysql',
                'host' => $data['host'],
                'port' => $data['port'],
                'database' => $data['database'],
                'username' => $data['username'],
                'password' => $password,
                'unix_socket' => '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'prefix_indexes' => true,
                'strict' => false,
                'engine' => null,
            ],
        ]);

        try {
            DB::purge($connection);

            DB::connection($connection)
                ->table('radacct')
                ->select('username')
                ->limit(1)
                ->first();

            return back()
                ->withInput()
                ->with('test_success', 'Connessione riuscita: tabella radacct leggibile.');
        } catch (Throwable $e) {
            // Il messaggio grezzo dell'eccezione può contenere dettagli
            // interni (host, percorsi, versione del driver, a volte perfino
            // frammenti della password nella stringa di connessione a
            // seconda del driver) - mai mostrarlo così com'è all'utente.
            // Resta comunque loggato per il debug.
            report($e);

            return back()
                ->withInput()
                ->with('test_error', 'Connessione non riuscita. Verifica host, porta, credenziali e che il database sia raggiungibile da questo server.');
        } finally {
            DB::purge($connection);
        }
    }

    public function destroy(FreeRadiusServer $server): RedirectResponse
    {
        $server->delete();

        return redirect()
            ->route('settings.freeradius')
            ->with('success', 'Configurazione FreeRADIUS eliminata.');
    }

    private function nextDefaultName(): string
    {
        $base = 'Nuovo Radius';

        if (! FreeRadiusServer::where('name', $base)->exists()) {
            return $base;
        }

        $number = 1;

        while (FreeRadiusServer::where('name', $base.' '.$number)->exists()) {
            $number++;
        }

        return $base.' '.$number;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
