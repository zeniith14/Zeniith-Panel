<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Ticket;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'channel' => 'panel',
            'customer_id' => Customer::factory(),
            'contact_email' => fake()->safeEmail(),
            'stage_id' => fn () => Stage::first('open')->id,
            'stage_changed_at' => now(),
            'priority' => 'medium',
        ];
    }

    public function stage(string $category): static
    {
        return $this->state(fn (): array => ['stage_id' => Stage::first($category)->id]);
    }
}
