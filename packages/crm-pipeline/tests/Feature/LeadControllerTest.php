<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\CrmPipeline\Models\Lead;
use Tests\TestCase;

class LeadControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_pipeline_board_lists_leads_grouped_by_stage(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        Lead::factory()->create(['company_name' => 'Nuovo Srl', 'stage' => 'new']);
        Lead::factory()->stage('proposal')->create(['company_name' => 'Proposta Srl']);

        $this->actingAs($admin)->get(route('leads.index'))->assertOk()->assertSee('id="crm-pipeline"', false);

        $this->actingAs($admin)
            ->getJson(route('leads.board'))
            ->assertOk()
            ->assertJsonCount(2, 'leads')
            ->assertJsonFragment(['company_name' => 'Nuovo Srl', 'stage' => 'new'])
            ->assertJsonFragment(['company_name' => 'Proposta Srl', 'stage' => 'proposal']);
    }

    public function test_board_actions_answer_in_json_with_the_updated_lead(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $this->actingAs($admin);

        $id = $this->postJson(route('leads.store'), ['company_name' => 'Json Srl', 'estimated_value' => 1200.5])
            ->assertOk()
            ->assertJsonPath('lead.stage', 'new')
            ->assertJsonPath('lead.estimated_value', 1200.5)
            ->json('lead.id');

        $this->patchJson(route('leads.stage', $id), ['stage' => 'proposal'])
            ->assertOk()
            ->assertJsonPath('lead.stage', 'proposal')
            ->assertJsonPath('lead.activities_count', 1);

        $this->postJson(route('leads.activities.store', $id), ['content' => 'Richiamare lunedì'])
            ->assertJsonPath('lead.activities_count', 2);

        $this->getJson(route('leads.activities.index', $id))
            ->assertJsonPath('activities.0.content', 'Richiamare lunedì')
            ->assertJsonPath('activities.0.author', $admin->name);

        $this->patchJson(route('leads.stage', $id), ['stage' => 'won'])->assertUnprocessable();
        $this->postJson(route('leads.convert', $id))->assertOk()->assertJsonPath('lead.stage', 'won');
        $this->postJson(route('leads.convert', $id))->assertUnprocessable();
    }

    public function test_board_data_requires_the_view_permission(): void
    {
        // Senza un utente root il pannello manda tutti al wizard di installazione.
        User::factory()->create(['role' => 'root']);
        $lead = Lead::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->getJson(route('leads.board'))->assertForbidden();
        $this->getJson(route('leads.activities.index', $lead))->assertForbidden();
    }

    public function test_a_lead_can_be_created(): void
    {
        $admin = User::factory()->create(['role' => 'root']);

        $this->actingAs($admin)->post(route('leads.store'), [
            'company_name' => 'Acme Srl',
            'email' => 'info@acme.test',
        ])->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('leads', ['company_name' => 'Acme Srl', 'stage' => 'new']);
    }

    public function test_moving_a_lead_to_lost_requires_no_special_stage_endpoint(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $lead = Lead::factory()->create(['stage' => 'new']);

        $this->actingAs($admin)->patch(route('leads.stage', $lead), [
            'stage' => 'lost',
            'lost_reason' => 'Prezzo troppo alto',
        ])->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'stage' => 'lost', 'lost_reason' => 'Prezzo troppo alto']);
    }

    public function test_converting_a_lead_creates_a_linked_customer(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $lead = Lead::factory()->create(['company_name' => 'Da Convertire Srl', 'stage' => 'proposal']);

        $this->actingAs($admin)->post(route('leads.convert', $lead));

        $lead->refresh();
        $this->assertSame('won', $lead->stage);
        $this->assertNotNull($lead->customer_id);
        $this->assertDatabaseHas('customers', ['name' => 'Da Convertire Srl']);
    }

    public function test_a_converted_lead_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $lead = Lead::factory()->create(['stage' => 'won', 'customer_id' => Customer::factory()->create()->id]);

        $this->actingAs($admin)->delete(route('leads.destroy', $lead))->assertForbidden();

        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
    }

    public function test_the_lead_history_appears_in_the_customer_record(): void
    {
        $customer = Customer::factory()->create();
        $lead = Lead::factory()->create(['customer_id' => $customer->id, 'estimated_value' => 4800]);
        $lead->activities()->create(['type' => 'note', 'content' => 'Chiede due sedi']);

        $this->actingAs(User::factory()->create(['role' => 'root']))
            ->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee('Trattative')
            ->assertSee('4.800 €');
        $this->getJson(route('clients.record.show', $customer))
            ->assertJsonFragment(['title' => 'Trattativa aperta'])
            ->assertJsonFragment(['title' => 'Nota sulla trattativa', 'body' => 'Chiede due sedi']);
    }
}
