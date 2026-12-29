<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\RecordActivity;
use App\Models\RecordChange;
use App\Models\RecordNote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\CustomerRecord\CustomerRecordSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerRecordTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::factory()->create(['name' => 'Cliente Prova', 'phone' => '02 0000001', 'status' => 'active']);
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    /** @return array<string, mixed> */
    private function activity(array $overrides = []): array
    {
        return ['type' => 'call', 'summary' => 'Richiamare per il rinnovo', 'due_date' => '2027-01-15', 'assigned_to_id' => null, ...$overrides];
    }

    public function test_the_page_shows_main_data_and_linked_records(): void
    {
        CustomerSite::factory()->create(['customer_id' => $this->customer->id, 'name' => 'Sede centrale']);

        $this->actingAs($this->userWith('clients.view', 'clients.notes', 'documents.view'))
            ->get(route('clients.show', $this->customer))
            ->assertOk()
            ->assertSee('id="customer-record"', false)
            ->assertSee('Record collegati')
            ->assertSee('Contratti')
            ->assertDontSee('Ordini di lavoro</span>', false)
            ->assertSee('Sede centrale')
            ->assertSee('Scrivi nota');
    }

    public function test_the_page_hides_write_buttons_without_the_permission(): void
    {
        $this->actingAs($this->userWith('clients.view'))
            ->get(route('clients.show', $this->customer))
            ->assertOk()
            ->assertDontSee('Scrivi nota')
            ->assertDontSee('Record collegati');
    }

    public function test_reading_needs_clients_view_and_writing_needs_clients_notes(): void
    {
        $note = $this->customer->notes()->create(['body' => 'Nota']);
        $activity = $this->customer->activities()->create($this->activity());

        $this->actingAs(User::factory()->create())->getJson(route('clients.record.show', $this->customer))->assertForbidden();

        $this->actingAs($this->userWith('clients.view'));
        $this->getJson(route('clients.record.show', $this->customer))->assertOk()->assertJsonPath('notes_count', 1);
        $this->postJson(route('clients.record.notes.store', $this->customer), ['body' => 'No'])->assertForbidden();
        $this->deleteJson(route('clients.record.notes.destroy', [$this->customer, $note->id]))->assertForbidden();
        $this->postJson(route('clients.record.activities.store', $this->customer), $this->activity())->assertForbidden();
        $this->putJson(route('clients.record.activities.update', [$this->customer, $activity->id]), $this->activity())->assertForbidden();
        $this->patchJson(route('clients.record.activities.complete', [$this->customer, $activity->id]), ['completed' => true])->assertForbidden();
        $this->deleteJson(route('clients.record.activities.destroy', [$this->customer, $activity->id]))->assertForbidden();
    }

    public function test_a_note_is_added_to_the_timeline_and_only_its_author_or_root_deletes_it(): void
    {
        $author = $this->userWith('clients.view', 'clients.notes');

        $response = $this->actingAs($author)
            ->postJson(route('clients.record.notes.store', $this->customer), ['body' => 'Preferisce essere chiamato al mattino'])
            ->assertOk()
            ->assertJsonPath('notes.0.author', $author->name)
            ->assertJsonPath('notes.0.can_delete', true)
            ->assertJsonPath('notes.0.body', 'Preferisce essere chiamato al mattino');
        $noteId = $response->json('notes.0.note_id');
        // Il numero della nota non riparte da 1 su MySQL e PostgreSQL.
        $response->assertJsonFragment(['key' => "note-{$noteId}"]);

        $this->actingAs($this->userWith('clients.view', 'clients.notes'));
        $this->getJson(route('clients.record.show', $this->customer))->assertJsonPath('notes.0.can_delete', false);
        $this->deleteJson(route('clients.record.notes.destroy', [$this->customer, $noteId]))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'root']))
            ->deleteJson(route('clients.record.notes.destroy', [$this->customer, $noteId]))
            ->assertOk()
            ->assertJsonPath('notes_count', 0);
    }

    public function test_an_empty_note_is_refused(): void
    {
        $this->actingAs($this->userWith('clients.view', 'clients.notes'))
            ->postJson(route('clients.record.notes.store', $this->customer), ['body' => '   '])
            ->assertJsonValidationErrors(['body' => 'Scrivi il testo della nota.']);
    }

    public function test_an_activity_is_planned_edited_completed_and_reopened(): void
    {
        $user = $this->userWith('clients.view', 'clients.notes');
        $colleague = User::factory()->create();
        $this->customer->activities()->create($this->activity(['summary' => 'Più lontana', 'due_date' => '2027-03-01']));
        $this->actingAs($user);

        $id = $this->postJson(route('clients.record.activities.store', $this->customer), $this->activity(['assigned_to_id' => $colleague->id]))
            ->assertOk()
            ->assertJsonCount(2, 'activities')
            ->assertJsonPath('activities.0.due_date', '2027-01-15')
            ->assertJsonPath('activities.0.assigned_to.name', $colleague->name)
            ->json('activities.0.id');

        $this->putJson(route('clients.record.activities.update', [$this->customer, $id]), $this->activity(['type' => 'meeting', 'due_date' => '2027-01-20']))
            ->assertOk()
            ->assertJsonPath('activities.0.type', 'meeting')
            ->assertJsonPath('activities.0.due_date', '2027-01-20');

        $this->patchJson(route('clients.record.activities.complete', [$this->customer, $id]), ['completed' => true])
            ->assertOk()
            ->assertJsonCount(1, 'activities')
            ->assertJsonFragment(['key' => "activity-{$id}", 'title' => 'Attività completata', 'author' => $user->name]);

        // Una completata resta nello storico: non si modifica né si elimina.
        $this->deleteJson(route('clients.record.activities.destroy', [$this->customer, $id]))->assertNotFound();

        $this->patchJson(route('clients.record.activities.complete', [$this->customer, $id]), ['completed' => false])
            ->assertOk()
            ->assertJsonCount(2, 'activities')
            ->assertJsonMissing(['key' => "activity-{$id}"]);

        $this->deleteJson(route('clients.record.activities.destroy', [$this->customer, $id]))->assertOk()->assertJsonCount(1, 'activities');
    }

    public function test_an_activity_needs_valid_data(): void
    {
        $this->actingAs($this->userWith('clients.view', 'clients.notes'))
            ->postJson(route('clients.record.activities.store', $this->customer), ['type' => 'altro', 'summary' => '', 'due_date' => 'domani', 'assigned_to_id' => 999])
            ->assertJsonValidationErrors(['type', 'summary', 'due_date', 'assigned_to_id']);
    }

    public function test_notes_and_activities_of_another_customer_are_not_reachable(): void
    {
        $other = Customer::factory()->create();
        $note = $other->notes()->create(['body' => 'Altro cliente']);
        $activity = $other->activities()->create($this->activity());

        $this->actingAs(User::factory()->create(['role' => 'root']));
        $this->deleteJson(route('clients.record.notes.destroy', [$this->customer, $note->id]))->assertNotFound();
        $this->patchJson(route('clients.record.activities.complete', [$this->customer, $activity->id]), ['completed' => true])->assertNotFound();
        $this->getJson(route('clients.record.show', $this->customer))->assertJsonPath('notes_count', 0)->assertJsonCount(0, 'activities');
    }

    public function test_changes_to_customer_data_are_tracked_with_old_and_new_values(): void
    {
        $user = $this->userWith('clients.view');
        $this->actingAs($user);

        $this->customer->update(['phone' => '02 0000002', 'status' => 'suspended']);
        $this->customer->update(['audit_recipients' => 'report@example.com']);

        $this->assertSame(1, RecordChange::query()->count());
        $this->getJson(route('clients.record.show', $this->customer))->assertJsonFragment([
            'title' => 'Dati modificati',
            'text' => 'Telefono da 02 0000001 a 02 0000002; Stato da Attivo a Sospeso',
            'author' => $user->name,
        ]);
    }

    public function test_the_timeline_follows_the_permissions_of_each_module(): void
    {
        $site = CustomerSite::factory()->create(['customer_id' => $this->customer->id]);
        $workOrder = WorkOrder::factory()->create(['customer_site_id' => $site->id, 'title' => 'Installazione antenna']);
        $workOrder->logs()->create(['action' => 'created']);
        $document = Document::factory()->create(['customer_id' => $this->customer->id, 'title' => 'Contratto fibra']);
        DocumentVersion::factory()->create(['document_id' => $document->id]);
        Document::factory()->create(['customer_id' => $this->customer->id, 'type' => 'intervention_report', 'title' => 'Rapporto senza versioni']);
        Document::factory()->create(['title' => 'Contratto di un altro']);

        $this->actingAs($this->userWith('clients.view'))
            ->getJson(route('clients.record.show', $this->customer))
            ->assertJsonMissing(['text' => 'Contratto fibra'])
            ->assertJsonMissing(['text' => 'Installazione antenna'])
            ->assertJsonFragment(['title' => 'Cliente creato']);

        $texts = $this->actingAs(User::factory()->create(['role' => 'root']))
            ->getJson(route('clients.record.show', $this->customer))
            ->json('timeline.*.text');

        $this->assertContains('Contratto fibra', $texts);
        $this->assertContains('Rapporto senza versioni', $texts);
        $this->assertContains('Installazione antenna', $texts);
        $this->assertNotContains('Contratto di un altro', $texts);
    }

    public function test_the_timeline_is_sorted_and_loads_more_on_request(): void
    {
        foreach (range(1, 35) as $number) {
            $note = new RecordNote(['body' => "Nota {$number}"]);
            $note->created_at = now()->addMinutes($number);
            $this->customer->notes()->save($note);
        }

        $this->actingAs($this->userWith('clients.view'));
        $this->getJson(route('clients.record.show', $this->customer))
            ->assertJsonCount(30, 'timeline')
            ->assertJsonPath('timeline.0.body', 'Nota 35')
            ->assertJsonPath('has_more', true);
        $this->getJson(route('clients.record.show', [$this->customer, 'limit' => 60]))
            ->assertJsonCount(36, 'timeline')
            ->assertJsonPath('timeline.35.title', 'Cliente creato')
            ->assertJsonPath('has_more', false);
    }

    public function test_a_failing_source_does_not_break_the_page(): void
    {
        $failing = new class implements CustomerRecordSource
        {
            public function permission(): ?string
            {
                return null;
            }

            public function counters(Customer $customer, User $user): array
            {
                throw new RuntimeException('Plugin guasto');
            }

            public function events(Customer $customer, User $user, int $limit): iterable
            {
                yield from [];
                throw new RuntimeException('Plugin guasto');
            }
        };
        $this->app->instance($failing::class, $failing);
        $this->app->make(CustomerRecordRegistry::class)->register($failing::class);

        $this->actingAs($this->userWith('clients.view'));
        $this->get(route('clients.show', $this->customer))->assertOk();
        $this->getJson(route('clients.record.show', $this->customer))->assertOk()->assertJsonFragment(['title' => 'Cliente creato']);
    }

    public function test_deleting_a_customer_removes_its_notes_activities_and_changes(): void
    {
        $this->customer->notes()->create(['body' => 'Nota']);
        $this->customer->activities()->create($this->activity());
        $this->customer->update(['phone' => '1']);

        $this->customer->delete();

        $this->assertSame([0, 0, 0], [RecordNote::query()->count(), RecordActivity::query()->count(), RecordChange::query()->count()]);
    }

    public function test_the_migration_grants_the_permission_to_roles_that_edit_customers(): void
    {
        $migration = require database_path('migrations/2026_12_28_210001_add_clients_notes_permission.php');
        $migration->down();
        $editor = Role::create(['name' => 'editor-prova'])->givePermissionTo(Permission::findOrCreate('clients.edit'));
        $viewer = Role::create(['name' => 'viewer-prova'])->givePermissionTo(Permission::findOrCreate('clients.view'));

        $migration->up();

        $this->assertTrue($editor->fresh()->hasPermissionTo('clients.notes'));
        $this->assertFalse($viewer->fresh()->hasPermissionTo('clients.notes'));
    }
}
