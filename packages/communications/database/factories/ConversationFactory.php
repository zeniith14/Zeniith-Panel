<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Communications\Models\Conversation;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function definition(): array
    {
        return ['channel' => 'email', 'subject' => 'Richiesta', 'status' => 'open', 'contact_address' => fake()->safeEmail(), 'last_message_at' => now()];
    }
}
