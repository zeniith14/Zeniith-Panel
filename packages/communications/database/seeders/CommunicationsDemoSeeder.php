<?php

namespace Modules\Communications\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Communications\Models\CannedResponse;
use Modules\Communications\Models\TeamChannel;

/** Dati dimostrativi inventati per Comunicazioni e Telefono. */
class CommunicationsDemoSeeder extends Seeder
{
    public function run(): void
    {
        CannedResponse::query()->firstOrCreate(
            ['shortcut' => 'orari'],
            [
                'title' => 'Orari di assistenza',
                'body' => 'Gentile {cliente}, il nostro team è disponibile dal lunedì al venerdì dalle 08:30 alle 18:00. A presto, {operatore}.',
            ],
        );

        CannedResponse::query()->firstOrCreate(
            ['shortcut' => 'presa_in_carico'],
            [
                'title' => 'Presa in carico richiesta',
                'body' => 'Gentile {cliente}, abbiamo preso in carico la sua segnalazione e la aggiorneremo al più presto. Cordiali saluti, {operatore}.',
            ],
        );

        TeamChannel::query()->firstOrCreate(
            ['slug' => 'generale'],
            [
                'name' => 'Generale',
                'description' => 'Comunicazioni rapide per tutta la squadra.',
                'is_private' => false,
            ],
        );
    }
}
