<?php

namespace Modules\Marketing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Marketing\Models\MarketingList;
use Modules\Marketing\Models\MarketingTemplate;

/** Dati dimostrativi inventati per Marketing. */
class MarketingDemoSeeder extends Seeder
{
    public function run(): void
    {
        MarketingList::query()->firstOrCreate(
            ['name' => 'Clienti attivi — Comunicazioni di servizio'],
            ['description' => 'Lista principale per aggiornamenti e novità di prodotto.'],
        );

        MarketingTemplate::query()->firstOrCreate(
            ['name' => 'Newsletter mensile'],
            [
                'subject' => 'Aggiornamenti del mese per {azienda}',
                'body' => "Buongiorno {nome},\n\necco le novità principali di questo mese pensate per **{azienda}**.\n\n- Miglioramenti di servizio\n- Nuove funzionalità del portale",
            ],
        );
    }
}
