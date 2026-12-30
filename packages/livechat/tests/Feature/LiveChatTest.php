<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Livechat\Models\Chat;
use Tests\TestCase;

class LiveChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitor_and_agent_exchange_messages_until_closed(): void
    {
        $this->post(route('chat.open'), ['visitor_name' => 'Ada Prova', 'body' => 'Buongiorno'])->assertRedirect();
        $chat = Chat::query()->sole();
        $this->get(route('chat.show', $chat->token))->assertOk();
        $this->get(route('chat.show', 'sbagliato'))->assertNotFound();

        $agent = User::factory()->create(['role' => 'root']);
        $this->actingAs($agent)->post(route('livechat.reply', $chat->id), ['body' => 'Eccomi']);
        $this->get(route('livechat.index', ['chat' => $chat->id]))->assertOk()->assertSee('Buongiorno');
        auth()->logout();
        $this->getJson(route('chat.messages', $chat->token))->assertOk()->assertJsonPath('messages.1.body', 'Eccomi')->assertJsonPath('messages.1.mine', false);
        $this->postJson(route('chat.send', $chat->token), ['body' => 'Grazie'])->assertCreated();

        $this->actingAs($agent)->post(route('livechat.close', $chat->id));
        auth()->logout();
        $this->postJson(route('chat.send', $chat->token), ['body' => 'Ancora'])->assertStatus(410);
    }
}
