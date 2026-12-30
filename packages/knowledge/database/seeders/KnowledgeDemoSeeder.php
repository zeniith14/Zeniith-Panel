<?php

namespace Modules\Knowledge\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Knowledge\Models\KnowledgeArticle;
use Modules\Knowledge\Models\KnowledgeSpace;

/** Dati dimostrativi inventati per Knowledge Base. */
class KnowledgeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $internal = KnowledgeSpace::query()->firstOrCreate(
            ['slug' => 'procedure-interne'],
            ['name' => 'Procedure interne', 'description' => 'Guide operative per il team', 'visibility' => 'internal'],
        );

        $public = KnowledgeSpace::query()->firstOrCreate(
            ['slug' => 'faq-clienti'],
            ['name' => 'FAQ Clienti', 'description' => 'Risposte rapide pubbliche', 'visibility' => 'public'],
        );

        if (KnowledgeArticle::query()->exists()) {
            return;
        }

        $a1 = KnowledgeArticle::query()->create([
            'space_id' => $internal->id,
            'title' => 'Checklist attivazione nuovo cliente',
            'slug' => 'checklist-attivazione-nuovo-cliente',
            'summary' => 'Passaggi standard dall\'ordine alla consegna.',
            'body' => "## Passaggi principali\n\n1. Verificare anagrafica e codice SDI.\n2. Caricare contratto firmato in Documenti.\n3. Aprire ordine di lavoro al reparto tecnico.",
            'tags' => 'onboarding, clienti',
            'status' => 'published',
            'is_pinned' => true,
            'published_at' => now(),
        ]);
        $a1->createRevision(null, 'Versione iniziale');

        $a2 = KnowledgeArticle::query()->create([
            'space_id' => $public->id,
            'title' => 'Orari e contatti dell\'assistenza',
            'slug' => 'orari-e-contatti-assistenza',
            'summary' => 'Come aprire una segnalazione e tempi di risposta.',
            'body' => 'Il supporto è attivo dal lunedì al venerdì dalle **08:30 alle 18:00**.',
            'tags' => 'assistenza, faq',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $a2->createRevision(null, 'Versione iniziale');
    }
}
