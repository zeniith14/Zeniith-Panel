<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\CrmPipeline\Models\Lead;
use Tests\TestCase;

class CrmDailyWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->root = User::factory()->create(['role' => 'root']));
    }

    public function test_creating_a_lead_keeps_its_priority_and_warns_about_duplicates(): void
    {
        Customer::factory()->create(['email' => 'info@esempio.test', 'status' => 'active']);

        $this->postJson(route('leads.store'), ['company_name' => 'Prova Uno', 'email' => 'INFO@esempio.test', 'priority' => '3'])
            ->assertOk()->assertJsonPath('lead.priority', 3)->assertJsonPath('warning', 'Attenzione: questa email è già di un cliente.');
        $this->postJson(route('leads.store'), ['company_name' => 'Prova Due', 'priority' => null])
            ->assertOk()->assertJsonPath('lead.priority', 0)->assertJsonPath('warning', null);
    }

    public function test_the_agenda_lists_open_todos_by_due_date(): void
    {
        $lead = Lead::factory()->create(['company_name' => 'Prova Agenda', 'owner_id' => $this->root->id]);
        foreach (['2027-02-01' => 'dopo', '2027-01-01' => 'prima'] as $date => $summary) {
            $lead->todos()->create(['type' => 'call', 'summary' => $summary, 'due_date' => $date, 'assigned_to_id' => $this->root->id, 'created_by_id' => $this->root->id]);
        }

        $this->getJson(route('leads.agenda'))->assertOk()
            ->assertJsonPath('todos.0.summary', 'prima')->assertJsonPath('todos.1.lead.company_name', 'Prova Agenda');
    }

    public function test_leads_are_exported_and_imported_as_csv(): void
    {
        Lead::factory()->create(['company_name' => '=HYPERLINK("x")', 'email' => 'gia@esempio.test', 'owner_id' => $this->root->id]);

        $csv = $this->get(route('leads.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        $file = UploadedFile::fake()->createWithContent('lead.csv', "Azienda;Email;Valore\nNuova Prova;nuova@esempio.test;1200,50\nDoppione;GIA@esempio.test;\n");
        $this->post(route('leads.import'), ['file' => $file])->assertSessionHas('status', 'Lead importati: 1. Saltati perché già presenti: 1.');
        $this->assertSame('1200.50', (string) Lead::query()->where('company_name', 'Nuova Prova')->sole()->estimated_value);

        $bad = UploadedFile::fake()->createWithContent('lead.csv', "Azienda;Email\nRiga buona;\nRiga rotta;non-una-email\n");
        $this->post(route('leads.import'), ['file' => $bad])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('leads', ['company_name' => 'Riga buona']);
    }
}
