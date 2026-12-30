<?php

namespace Tests\Feature;

use App\Contracts\QualityGate;
use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Quality\Models\Check;
use Tests\TestCase;

class QualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_checks_open_once_and_block_until_passed(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $item = CatalogItem::factory()->create();
        $this->actingAs($user)->post(route('quality.points.store'), ['name' => 'Aspetto', 'is_active' => 1])->assertSessionHasNoErrors();
        $gate = app(QualityGate::class);
        $gate->open('PROVA-1', $item->id);
        $gate->open('PROVA-1', $item->id);
        $check = Check::query()->sole();
        $this->assertStringContainsString('da fare', $gate->blocking('PROVA-1'));

        $this->post(route('quality.record', $check->id), ['result' => 'fail'])->assertSessionHasErrors('note');
        $this->post(route('quality.record', $check->id), ['result' => 'fail', 'note' => 'Graffio']);
        $this->assertStringContainsString('falliti', $gate->blocking('PROVA-1'));
        $this->post(route('quality.record', $check->id), ['result' => 'pass']);
        $this->assertNull($gate->blocking('PROVA-1'));
        $this->post(route('quality.record', $check->id), ['result' => 'fail', 'note' => 'x'])->assertStatus(422);
        $this->get(route('quality.index', ['all' => 1]))->assertOk()->assertSee('PROVA-1');
    }
}
