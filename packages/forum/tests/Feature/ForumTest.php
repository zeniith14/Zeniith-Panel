<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Forum\Models\Topic;
use Tests\TestCase;

class ForumTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_is_public_before_approval(): void
    {
        $this->post(route('questions.store'), ['title' => 'Domanda di prova', 'body' => 'Testo', 'author_name' => 'Pia'])->assertSessionHasNoErrors();
        $topic = Topic::query()->sole();
        $this->get(route('questions.index'))->assertDontSee('Domanda di prova</strong>', false);
        $this->get(route('questions.show', $topic->id))->assertNotFound();

        $user = User::factory()->create(['role' => 'root']);
        $this->actingAs($user)->post(route('forum.topic', $topic->id), ['action' => 'approve']);
        $this->post(route('forum.answer', $topic->id), ['body' => 'Fai così']);
        auth()->logout();
        $this->post(route('questions.reply', $topic->id), ['body' => 'Risposta in attesa', 'author_name' => 'Ugo']);
        $this->get(route('questions.show', $topic->id))->assertOk()->assertSee('Fai così')->assertDontSee('Risposta in attesa');

        $this->actingAs($user)->post(route('forum.topic', $topic->id), ['action' => 'close']);
        $this->get(route('forum.index'))->assertOk()->assertSee('Risposta in attesa');
        auth()->logout();
        $this->post(route('questions.reply', $topic->id), ['body' => 'Tardi', 'author_name' => 'Ugo'])->assertNotFound();
    }
}
