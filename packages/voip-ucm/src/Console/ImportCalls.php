<?php

namespace Modules\VoipUcm\Console;

use App\Models\CustomerSite;
use Illuminate\Console\Command;
use Modules\VoipUcm\Services\UcmApiService;
use Throwable;

class ImportCalls extends Command
{
    protected $signature = 'voip-ucm:import-calls';

    protected $description = 'Annuncia le telefonate con l\'esterno del proprio centralino';

    public function handle(UcmApiService $ucm): int
    {
        $site = CustomerSite::query()->find(config('voip-ucm.call_log.site_id'));

        if ($site === null || ! $site->hasUcmIntegration()) {
            $this->warn('Nessuna sede con centralino indicata in UCM_CALL_LOG_SITE.');

            return self::SUCCESS;
        }

        try {
            // Si ripassa l'ultimo giorno: chi registra scarta i doppioni.
            $this->info($ucm->announceCalls($site, now()->subDay(), now()).' chiamate annunciate.');
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
