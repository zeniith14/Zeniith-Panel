<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Website\Models\Page;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_published_pages_are_public_and_the_contact_form_reaches_the_crm(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $this->actingAs($user)->post(route('website.store'), ['kind' => 'page', 'title' => 'Chi siamo', 'body' => '**Ciao** <script>alert(1)</script> [x](javascript:alert(1))', 'in_menu' => 1])->assertSessionHasNoErrors();
        $page = Page::query()->sole();
        auth()->logout();
        $this->get(route('site.page', $page->slug))->assertNotFound();
        $page->update(['is_published' => true]);
        $this->get(route('site.page', $page->slug))->assertOk()->assertSee('<strong>Ciao</strong>', false)->assertDontSee('<script>alert', false)->assertDontSee('javascript:alert', false);

        $form = ['name' => 'Sara Prova', 'email' => 'sara@example.test', 'message' => 'Vorrei informazioni', 'consent' => 1];
        $this->post(route('site.send'), $form + ['website' => 'x'])->assertSessionHasErrors('website');
        $this->post(route('site.send'), $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leads', ['email' => 'sara@example.test', 'source' => 'Sito web']);
        $this->get(route('site.home'))->assertOk();
        $this->get(route('site.blog'))->assertOk();
        $this->actingAs($user)->get(route('website.index'))->assertOk()->assertSee('Sara Prova');
    }
}
