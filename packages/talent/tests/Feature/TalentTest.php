<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Talent\Models\Review;
use Modules\Talent\Models\Skill;
use Tests\TestCase;

class TalentTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_side_writes_only_its_part_of_a_review(): void
    {
        $boss = User::factory()->create(['role' => 'root']);
        $worker = User::factory()->create();
        $worker->givePermissionTo('talent.self');
        $this->actingAs($boss)->post(route('talent.skills.store'), ['name' => 'Fibra'])->assertSessionHasNoErrors();
        $this->post(route('talent.levels.store'), ['skill_id' => Skill::query()->sole()->id, 'user_id' => $worker->id, 'level' => 3]);
        $this->post(route('talent.reviews.store'), ['user_id' => $boss->id, 'reviewer_id' => $boss->id, 'due_on' => '2026-12-31'])->assertSessionHasErrors('reviewer_id');
        $this->post(route('talent.reviews.store'), ['user_id' => $worker->id, 'reviewer_id' => $boss->id, 'due_on' => '2026-12-31']);
        $review = Review::query()->sole();

        $this->actingAs($worker)->put(route('talent.reviews.write', $review->id), ['self_assessment' => 'Bene', 'feedback' => 'Ottimo', 'close' => 1]);
        $this->assertSame([null, null], [$review->fresh()->feedback, $review->fresh()->closed_at]);
        $this->get(route('talent.index'))->assertOk()->assertSee('Fibra');
        $this->post(route('talent.skills.store'), ['name' => 'No'])->assertForbidden();
        $this->actingAs($boss)->put(route('talent.reviews.write', $review->id), ['feedback' => 'Continua', 'close' => 1])->assertSessionHasNoErrors();
        $this->put(route('talent.reviews.write', $review->id), ['feedback' => 'Altro'])->assertStatus(422);
    }
}
