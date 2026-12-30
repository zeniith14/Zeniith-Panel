<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\CrmPipeline\Models\Lead;
use Tests\TestCase;

class LeadMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicates_are_found_and_merged_keeping_history(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $keep = Lead::factory()->create(['company_name' => 'Alfa Esempio', 'email' => null, 'phone' => '+39 02 1234567', 'notes' => 'Prima', 'priority' => 1, 'owner_id' => $root->id]);
        $copy = Lead::factory()->create(['company_name' => 'Altro nome', 'email' => 'info@alfa.test', 'phone' => '021234567', 'notes' => 'Seconda', 'priority' => 3, 'owner_id' => $root->id]);
        $other = Lead::factory()->create(['company_name' => 'Beta', 'email' => 'beta@example.test', 'phone' => '06 7654321']);
        $copy->todos()->create(['type' => 'call', 'summary' => 'Richiamare', 'due_date' => now(), 'assigned_to_id' => $root->id, 'created_by_id' => $root->id]);

        $this->actingAs($root)->getJson(route('leads.duplicates', $keep))->assertOk()->assertJsonCount(1, 'duplicates')->assertJsonPath('duplicates.0.id', $copy->id);
        $this->postJson(route('leads.merge', $keep), ['duplicate_id' => $other->id])->assertNotFound();
        $this->postJson(route('leads.merge', $keep), ['duplicate_id' => $copy->id])->assertOk()->assertJsonPath('removed', $copy->id);

        $keep->refresh();
        $this->assertSame('info@alfa.test', $keep->email);
        $this->assertSame(3, $keep->priority);
        $this->assertStringContainsString('Seconda', $keep->notes);
        $this->assertSame(1, $keep->todos()->count());
        $this->assertModelMissing($copy);

        $editor = User::factory()->create();
        $editor->givePermissionTo('leads.view', 'leads.view_all', 'leads.edit');
        $this->actingAs($editor)->postJson(route('leads.merge', $keep), ['duplicate_id' => $other->id])->assertForbidden();
        $this->getJson(route('leads.board'))->assertOk()->assertJsonFragment(['Prezzo troppo alto']);
    }
}
