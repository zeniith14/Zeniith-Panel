<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Knowledge\Models\KnowledgeArticle;
use Modules\Knowledge\Models\KnowledgeSpace;
use Tests\TestCase;

class KnowledgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_spaces_articles_revisions_restore_and_public_kb_isolation(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $reader = User::factory()->create();
        $reader->givePermissionTo('knowledge.view');

        $this->actingAs($admin)->post(route('knowledge.spaces.store'), [
            'name' => 'Procedure Interne',
            'visibility' => 'internal',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('knowledge.spaces.store'), [
            'name' => 'FAQ Clienti',
            'visibility' => 'public',
        ])->assertRedirect();

        $internalSpace = KnowledgeSpace::query()->where('slug', 'procedure-interne')->sole();
        $publicSpace = KnowledgeSpace::query()->where('slug', 'faq-clienti')->sole();

        // Articolo interno pubblicato: NON deve apparire su /kb
        $this->actingAs($admin)->post(route('knowledge.articles.store'), [
            'space_id' => $internalSpace->id,
            'title' => 'Credenziali server interno',
            'body' => 'Solo per il team.',
            'publish_now' => true,
        ])->assertRedirect();

        // Articolo pubblico in bozza, poi modificato e pubblicato
        $this->actingAs($admin)->post(route('knowledge.articles.store'), [
            'space_id' => $publicSpace->id,
            'title' => 'Come configurare la posta',
            'summary' => 'Guida IMAP/SMTP',
            'body' => "# Versione 1\nImposta porta **993**.",
            'tags' => 'posta, imap',
        ])->assertRedirect();

        $publicArticle = KnowledgeArticle::query()->where('space_id', $publicSpace->id)->sole();
        $this->assertSame('draft', $publicArticle->status);
        $this->assertSame(1, $publicArticle->revisions()->count());

        // Bozza non accessibile dal pubblico
        auth()->logout();
        $this->get(route('knowledge.public.show', [$publicSpace->slug, $publicArticle->slug]))->assertNotFound();

        // Modifica crea v2, poi ripristino v1 crea v3
        $this->actingAs($admin)->put(route('knowledge.articles.update', $publicArticle), [
            'space_id' => $publicSpace->id,
            'title' => 'Come configurare la posta (v2)',
            'body' => "# Versione 2\nNuovo testo <script>alert(1)</script>.",
            'change_note' => 'Aggiornamento porte',
        ])->assertRedirect();

        $this->assertSame(2, $publicArticle->revisions()->count());
        $this->assertStringNotContainsString('<script>', $publicArticle->fresh()->renderedHtml());

        $v1 = $publicArticle->revisions()->where('version_number', 1)->sole();
        $this->actingAs($admin)->post(route('knowledge.articles.revisions.restore', [$publicArticle, $v1]))->assertRedirect();
        $this->assertSame('Come configurare la posta', $publicArticle->fresh()->title);
        $this->assertSame(3, $publicArticle->revisions()->count());

        // Pubblica e verifica /kb pubblico
        $this->actingAs($admin)->post(route('knowledge.articles.publish', $publicArticle), ['status' => 'published'])->assertRedirect();

        auth()->logout();
        $this->get(route('knowledge.public.index'))
            ->assertOk()
            ->assertSee('Come configurare la posta')
            ->assertDontSee('Credenziali server interno');

        $this->get(route('knowledge.public.show', [$publicSpace->slug, $publicArticle->slug]))
            ->assertOk()
            ->assertSee('Imposta porta');

        $this->post(route('knowledge.public.feedback', [$publicSpace->slug, $publicArticle->slug]), ['helpful' => true])->assertRedirect();
        $this->assertSame(1, $publicArticle->fresh()->helpful_yes);

        // Permessi e collegamento con Documenti
        $this->actingAs($reader)->get(route('knowledge.articles.show', $publicArticle))->assertOk();
        $this->actingAs($reader)->get(route('knowledge.articles.create'))->assertForbidden();

        $doc = Document::factory()->create(['title' => 'Manuale IMAP PDF']);
        $this->actingAs($admin)->post(route('documents.links.store', $doc), [
            'type' => 'knowledge_article',
            'code' => "KB-{$publicArticle->id}",
        ])->assertRedirect();
        $this->assertDatabaseHas('document_links', ['document_id' => $doc->id, 'linkable_type' => 'knowledge_article', 'linkable_id' => $publicArticle->id]);
    }

    public function test_editing_a_page_already_on_the_portal_requires_publish_permission(): void
    {
        $editor = User::factory()->create();
        $editor->givePermissionTo('knowledge.view', 'knowledge.edit');
        $space = KnowledgeSpace::query()->create(['name' => 'Guide', 'slug' => 'guide', 'visibility' => 'public']);
        $article = KnowledgeArticle::query()->create([
            'space_id' => $space->id, 'title' => 'Orari', 'slug' => 'orari', 'body' => 'Testo approvato.', 'status' => 'published',
        ]);

        $this->actingAs($editor)->get(route('knowledge.articles.edit', $article))->assertForbidden();
        $this->actingAs($editor)->put(route('knowledge.articles.update', $article), [
            'space_id' => $space->id, 'title' => 'Orari', 'body' => 'Testo non approvato.',
        ])->assertForbidden();
        $this->assertSame('Testo approvato.', $article->fresh()->body);
    }
}
