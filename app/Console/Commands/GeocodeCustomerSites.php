<?php

namespace App\Console\Commands;

use App\Models\CustomerSite;
use App\Services\CustomerSiteGeocoder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

#[Signature('customers:geocode-sites {--limit=100 : Numero massimo di sedi da elaborare} {--delay=1100 : Pausa in millisecondi tra le richieste}')]
#[Description('Geolocalizza le sedi clienti senza coordinate usando il loro indirizzo')]
class GeocodeCustomerSites extends Command
{
    public function handle(CustomerSiteGeocoder $geocoder): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 1000],
        ]);
        $delay = filter_var($this->option('delay'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 10000],
        ]);

        if ($limit === false || $delay === false) {
            $this->error('Le opzioni --limit e --delay non sono valide.');

            return self::INVALID;
        }

        $sites = CustomerSite::query()
            ->where(function ($query): void {
                $query->whereNull('lat')->orWhereNull('lng');
            })
            ->where(function ($query): void {
                $query->whereNotNull('address')->orWhereNotNull('city');
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($sites->isEmpty()) {
            $this->info('Nessuna sede da geolocalizzare.');

            return self::SUCCESS;
        }

        $geocoded = 0;
        $notFound = 0;
        $progress = $this->output->createProgressBar($sites->count());
        $progress->start();

        foreach ($sites as $index => $site) {
            if ($geocoder->geocodeAndSave($site)) {
                $geocoded++;
            } else {
                $notFound++;
            }

            $progress->advance();

            if ($delay > 0 && $index < $sites->count() - 1) {
                Sleep::for($delay)->milliseconds();
            }
        }

        $progress->finish();
        $this->newLine(2);
        $this->info("Sedi geolocalizzate: {$geocoded}. Non trovate: {$notFound}.");

        return self::SUCCESS;
    }
}
