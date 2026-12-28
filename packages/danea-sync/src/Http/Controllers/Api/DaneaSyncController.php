<?php

namespace Modules\DaneaSync\Http\Controllers\Api;

use Modules\DaneaSync\Actions\SyncDaneaCustomers;
use App\Http\Controllers\Controller;
use Modules\DaneaSync\Http\Requests\DaneaSyncRequest;
use Modules\DaneaSync\Models\DaneaSyncCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class DaneaSyncController extends Controller
{
    /**
     * Riceve il payload JSON dallo script Python di importazione Danea e
     * delega l'allineamento atomico all'azione di dominio. CodAnagr è la
     * chiave stabile; i record marcati NO arrivano soltanto come codici da
     * escludere, senza trasmettere la loro anagrafica.
     *
     * Correzione (16/09/2026, code review Danea, "nessuna gestione
     * eccezioni"): SyncDaneaCustomers::execute() ora isola i fallimenti
     * per singolo cliente (vedi lì), ma un errore PRIMA di quel punto
     * (es. connessione al database persa) risalirebbe comunque fino a
     * qui - senza un try/catch esplicito, lo script Python riceverebbe la
     * pagina di errore HTML di Laravel invece di un JSON, che non sa
     * interpretare. Risposta di errore esplicita e prevedibile, mai
     * un'eccezione non gestita verso un client esterno.
     */
    public function sync(DaneaSyncRequest $request, SyncDaneaCustomers $syncCustomers): JsonResponse
    {
        $data = $request->validated();

        try {
            $result = $syncCustomers->execute(
                $data['customers'],
                $data['excluded_danea_codes'],
                $data['source_checksum'],
                $data['sync_command_id'] ?? null,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->releaseFailedCommand($data['sync_command_id'] ?? null);

            return response()->json([
                'status' => 'error',
                'message' => 'Sincronizzazione non riuscita, riprovare al prossimo ciclo.',
            ], 500);
        }

        return response()->json([
            'status' => 'ok',
            ...$result,
        ]);
    }

    public function pendingCommand(): JsonResponse
    {
        $command = DB::transaction(function (): ?DaneaSyncCommand {
            $pendingCommand = DaneaSyncCommand::query()
                ->where('status', 'pending')
                ->oldest('requested_at')
                ->lockForUpdate()
                ->first();

            if ($pendingCommand === null) {
                return null;
            }

            $pendingCommand->update(['status' => 'processing']);

            return $pendingCommand;
        });

        return response()->json([
            'status' => 'ok',
            'force_sync' => $command !== null,
            'sync_command_id' => $command?->id,
            'requested_at' => $command?->requested_at?->toIso8601String(),
        ]);
    }

    private function releaseFailedCommand(?int $syncCommandId): void
    {
        if ($syncCommandId === null) {
            return;
        }

        DaneaSyncCommand::query()
            ->whereKey($syncCommandId)
            ->where('status', 'processing')
            ->update(['status' => 'pending']);
    }
}
