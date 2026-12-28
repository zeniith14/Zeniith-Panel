<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkOrdersControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_can_view_the_list(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create(['title' => 'Installazione FTTH']);

        $response = $this->actingAs($root)->get(route('work-orders.index'));

        $response
            ->assertOk()
            ->assertSee('Ordini di lavoro')
            ->assertSee('Installazione FTTH');
    }

    public function test_the_list_is_paginated_and_prioritized_by_the_database(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->count(25)->for($site, 'site')->create(['priority' => 'low']);
        WorkOrder::factory()->for($site, 'site')->create([
            'title' => 'Guasto urgente',
            'priority' => 'urgent',
        ]);

        $this->actingAs($root)->get(route('work-orders.index'))
            ->assertOk()
            ->assertViewHas('workOrders', function (LengthAwarePaginator $workOrders): bool {
                return $workOrders->total() === 26
                    && $workOrders->count() === 25
                    && $workOrders->first()?->title === 'Guasto urgente';
            });
    }

    public function test_admin_can_create_a_work_order(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();

        $response = $this->actingAs($admin)->post(route('work-orders.store'), [
            'customer_site_id' => $site->id,
            'title' => 'Sopralluogo antenna',
            'description' => 'Verifica copertura sul tetto.',
            'scheduled_start' => '2026-09-01 09:00:00',
            'scheduled_end' => '2026-09-01 11:00:00',
            'status' => 'scheduled',
            'priority' => 'high',
            'technician_name' => 'Mario Rossi',
        ]);

        $response
            ->assertRedirect(route('work-orders.index'))
            ->assertSessionHas('status', 'Ordine di lavoro creato correttamente.');
        $this->assertDatabaseHas('work_orders', [
            'customer_site_id' => $site->id,
            'title' => 'Sopralluogo antenna',
            'status' => 'scheduled',
            'priority' => 'high',
            'technician_name' => 'Mario Rossi',
            'assigned_by_id' => $admin->id,
        ]);
    }

    public function test_a_new_work_order_can_be_assigned_to_a_real_account(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $technician = User::factory()->create();
        $site = CustomerSite::factory()->create();

        $this->actingAs($admin)->post(route('work-orders.store'), [
            'customer_site_id' => $site->id,
            'title' => 'Installazione router',
            'scheduled_start' => '2026-09-01 09:00:00',
            'scheduled_end' => '2026-09-01 11:00:00',
            'status' => 'scheduled',
            'priority' => 'medium',
            'technician_id' => $technician->id,
        ]);

        $this->assertDatabaseHas('work_orders', [
            'title' => 'Installazione router',
            'technician_id' => $technician->id,
        ]);
    }

    public function test_user_without_assign_permission_cannot_create_a_work_order(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $site = CustomerSite::factory()->create();

        $response = $this->actingAs($user)->post(route('work-orders.store'), [
            'customer_site_id' => $site->id,
            'title' => 'Intervento non autorizzato',
            'scheduled_start' => '2026-09-01 09:00:00',
            'scheduled_end' => '2026-09-01 11:00:00',
            'status' => 'scheduled',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('work_orders', ['title' => 'Intervento non autorizzato']);
    }

    public function test_list_shows_a_priority_badge_only_for_non_default_priority(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create(['title' => 'Intervento urgente', 'priority' => 'urgent']);
        WorkOrder::factory()->for($site, 'site')->create(['title' => 'Intervento normale', 'priority' => 'medium']);

        $response = $this->actingAs($root)->get(route('work-orders.index'));

        $response->assertOk()->assertSee('Urgente');
        // La priorità "media" è il default silenzioso: non deve comparire come
        // badge sulla card (la stringa "Media" esiste comunque nei <select>
        // dei modali "Nuovo"/"Modifica" - qui cerchiamo proprio la classe del
        // badge, che il markup usa SOLO quando la priorità non è "medium").
        $this->assertSame(0, substr_count($response->getContent(), 'bg-ink-100 text-ink-500">Media<'));
    }

    public function test_list_highlights_an_overdue_work_order(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create([
            'title' => 'Intervento scaduto',
            'status' => 'scheduled',
            'scheduled_start' => now()->subDays(2),
            'scheduled_end' => now()->subDay(),
        ]);

        $response = $this->actingAs($root)->get(route('work-orders.index'));

        $response->assertOk()->assertSee('border-critical-200', false);
    }

    public function test_list_shows_the_services_active_on_the_work_order_site(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        $site->assignments()->create(['service_type' => 'static_ip', 'label' => 'IP Statico', 'status' => 'active']);
        WorkOrder::factory()->for($site, 'site')->create(['title' => 'Intervento con servizi']);

        $response = $this->actingAs($root)->get(route('work-orders.index'));

        $response->assertOk()->assertSee('IP Statico');
    }

    public function test_urgent_work_orders_are_sorted_before_less_urgent_ones(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create([
            'title' => 'Prima in coda ma bassa priorità',
            'status' => 'scheduled',
            'priority' => 'low',
            'scheduled_start' => now()->addHour(),
        ]);
        WorkOrder::factory()->for($site, 'site')->create([
            'title' => 'Dopo in coda ma urgente',
            'status' => 'scheduled',
            'priority' => 'urgent',
            'scheduled_start' => now()->addDay(),
        ]);

        $html = $this->actingAs($root)->get(route('work-orders.index'))->getContent();

        $this->assertLessThan(
            strpos($html, 'Prima in coda ma bassa priorità'),
            strpos($html, 'Dopo in coda ma urgente'),
        );
    }

    public function test_intervention_report_link_only_shows_with_permission(): void
    {
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create(['title' => 'Da riparare']);

        $withPermission = User::factory()->create(['role' => 'root']);
        $withoutPermission = User::factory()->create();
        $withoutPermission->givePermissionTo(['work_orders.view', 'work_orders.move_status']);

        $this->actingAs($withPermission)->get(route('work-orders.index'))
            ->assertOk()
            ->assertSee('Compila rapporto');

        $this->actingAs($withoutPermission)->get(route('work-orders.index'))
            ->assertOk()
            ->assertDontSee('Compila rapporto');
    }

    public function test_end_time_must_be_after_start_time(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();

        $response = $this->actingAs($admin)->post(route('work-orders.store'), [
            'customer_site_id' => $site->id,
            'title' => 'Orario non valido',
            'scheduled_start' => '2026-09-01 11:00:00',
            'scheduled_end' => '2026-09-01 09:00:00',
            'status' => 'scheduled',
            'priority' => 'medium',
        ]);

        $response->assertSessionHasErrors([
            'scheduled_end' => 'La fine deve essere successiva all’inizio.',
        ]);
        $this->assertDatabaseMissing('work_orders', ['title' => 'Orario non valido']);
    }

    // -- Modifica di un ordine esistente (prima non esisteva affatto) -----

    public function test_a_user_with_assign_can_edit_an_existing_work_order(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $newSite = CustomerSite::factory()->create();
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Titolo originale']);

        $response = $this->actingAs($admin)->patch(route('work-orders.update', $workOrder), [
            'customer_site_id' => $newSite->id,
            'title' => 'Titolo aggiornato',
            'scheduled_start' => '2026-09-05 09:00:00',
            'scheduled_end' => '2026-09-05 10:00:00',
            'priority' => 'high',
        ]);

        $response->assertRedirect(route('work-orders.index'));
        $this->assertSame('Titolo aggiornato', $workOrder->fresh()->title);
        $this->assertSame($newSite->id, $workOrder->fresh()->customer_site_id);
    }

    public function test_a_user_without_assign_cannot_edit_a_work_order(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.move_status');
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Titolo originale']);

        $response = $this->actingAs($user)->patch(route('work-orders.update', $workOrder), [
            'customer_site_id' => $workOrder->customer_site_id,
            'title' => 'Non dovrebbe salvare',
            'scheduled_start' => '2026-09-05 09:00:00',
            'scheduled_end' => '2026-09-05 10:00:00',
            'priority' => 'high',
        ]);

        $response->assertForbidden();
        $this->assertSame('Titolo originale', $workOrder->fresh()->title);
    }

    // -- Cambio di stato: permesso diverso a seconda della destinazione ---

    public function test_move_status_permission_allows_scheduled_to_in_progress(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.move_status');
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'status' => 'scheduled',
            'technician_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->patch(route('work-orders.update-status', $workOrder), [
            'status' => 'in_progress',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'status' => 'in_progress']);
    }

    public function test_move_status_permission_alone_cannot_mark_completed(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.move_status');
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'status' => 'in_progress',
            'technician_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->patch(route('work-orders.update-status', $workOrder), [
            'status' => 'completed',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'status' => 'in_progress']);
    }

    public function test_complete_permission_can_mark_completed_without_move_status(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.complete');
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'status' => 'in_progress',
            'technician_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->patch(route('work-orders.update-status', $workOrder), [
            'status' => 'completed',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'status' => 'completed']);
    }

    public function test_a_completed_work_order_cannot_be_reopened_without_an_explicit_reopen_workflow(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.complete');
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'status' => 'completed',
            'technician_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->patch(route('work-orders.update-status', $workOrder), [
            'status' => 'in_progress',
        ]);

        $response->assertSessionHasErrors('status');
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'status' => 'completed']);
    }

    public function test_a_scheduled_work_order_must_start_before_it_can_be_completed(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.complete');
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'status' => 'scheduled',
            'technician_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->patch(route('work-orders.update-status', $workOrder), [
            'status' => 'completed',
        ]);

        $response->assertSessionHasErrors('status');
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'status' => 'scheduled']);
    }

    public function test_an_invalid_status_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['status' => 'scheduled']);

        $response = $this->actingAs($admin)->patchJson(route('work-orders.update-status', $workOrder), [
            'status' => 'not-a-real-status',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'status' => 'scheduled']);
    }

    // -- Visibilità a cascata ----------------------------------------------

    public function test_root_sees_every_work_order(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $other = User::factory()->create();
        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Di un altro', 'assigned_by_id' => $other->id]);

        $this->actingAs($root)->get(route('work-orders.index'))->assertSee('Di un altro');
    }

    public function test_a_technician_only_sees_work_orders_assigned_to_them(): void
    {
        $technician = User::factory()->create();
        $technician->givePermissionTo(['work_orders.view', 'work_orders.move_status']);
        $someoneElse = User::factory()->create();

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Il mio intervento', 'technician_id' => $technician->id]);
        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Intervento di un collega', 'technician_id' => $someoneElse->id]);

        $response = $this->actingAs($technician)->get(route('work-orders.index'));

        $response->assertSee('Il mio intervento')->assertDontSee('Intervento di un collega');
    }

    public function test_a_coordinator_only_sees_what_they_assigned_plus_the_unassigned_pool(): void
    {
        $coordinator = User::factory()->create();
        $coordinator->givePermissionTo(['work_orders.view', 'work_orders.assign']);
        $anotherCoordinator = User::factory()->create();

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Assegnato da me', 'assigned_by_id' => $coordinator->id]);
        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Ancora nel pool', 'assigned_by_id' => null]);
        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Assegnato da un altro coordinatore', 'assigned_by_id' => $anotherCoordinator->id]);

        $response = $this->actingAs($coordinator)->get(route('work-orders.index'));

        $response->assertSee('Assegnato da me')
            ->assertSee('Ancora nel pool')
            ->assertDontSee('Assegnato da un altro coordinatore');
    }

    public function test_a_user_with_only_the_view_permission_sees_nothing_not_assigned_to_them(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('work_orders.view');
        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['title' => 'Non dovrebbe vederlo']);

        $this->actingAs($user)->get(route('work-orders.index'))->assertDontSee('Non dovrebbe vederlo');
    }

    /**
     * Il caso "tecnico junior": vede i propri interventi in sola lettura,
     * senza dover avere anche move_status/complete solo per poterli vedere -
     * "vedere" e "poter agire" sono due cose separate (i pulsanti restano
     * gated a parte, qui verifichiamo solo la visibilità).
     */
    public function test_a_view_only_user_still_sees_their_own_assigned_work(): void
    {
        $junior = User::factory()->create();
        $junior->givePermissionTo('work_orders.view');
        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'title' => 'Il mio intervento da junior',
            'technician_id' => $junior->id,
        ]);

        $response = $this->actingAs($junior)->get(route('work-orders.index'));

        $response->assertSee('Il mio intervento da junior')
            ->assertDontSee('Segna completato')
            ->assertDontSee('Segna in corso')
            ->assertDontSee('Assegna / Modifica');
    }

    // -- Gerarchia delle azioni (stile Discord, sezione 11 della guida) ----

    public function test_a_user_with_a_higher_ranked_azione_sees_the_work_of_a_lower_ranked_one(): void
    {
        $juniorRole = Role::create(['name' => 'Tecnico', 'guard_name' => 'web', 'position' => 1]);
        $juniorRole->syncPermissions(['work_orders.view', 'work_orders.move_status']);
        $seniorRole = Role::create(['name' => 'Coordinatore', 'guard_name' => 'web', 'position' => 2]);
        $seniorRole->syncPermissions(['work_orders.view', 'work_orders.assign']);

        $junior = User::factory()->create();
        $junior->assignRole($juniorRole);
        $senior = User::factory()->create();
        $senior->assignRole($seniorRole);

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'title' => 'Del tecnico junior',
            'technician_id' => $junior->id,
        ]);

        $this->actingAs($senior)->get(route('work-orders.index'))->assertSee('Del tecnico junior');
    }

    public function test_a_lower_ranked_azione_does_not_see_the_work_of_a_higher_ranked_one(): void
    {
        $juniorRole = Role::create(['name' => 'Tecnico', 'guard_name' => 'web', 'position' => 1]);
        $juniorRole->syncPermissions(['work_orders.view', 'work_orders.move_status']);
        $seniorRole = Role::create(['name' => 'Coordinatore', 'guard_name' => 'web', 'position' => 2]);
        $seniorRole->syncPermissions(['work_orders.view', 'work_orders.assign']);

        $junior = User::factory()->create();
        $junior->assignRole($juniorRole);
        $senior = User::factory()->create();
        $senior->assignRole($seniorRole);

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'title' => 'Del coordinatore',
            'assigned_by_id' => $senior->id,
        ]);

        $this->actingAs($junior)->get(route('work-orders.index'))->assertDontSee('Del coordinatore');
    }

    public function test_two_azioni_with_the_same_rank_do_not_see_each_other(): void
    {
        $roleA = Role::create(['name' => 'Coordinatore A', 'guard_name' => 'web', 'position' => 1]);
        $roleA->syncPermissions(['work_orders.view', 'work_orders.assign']);
        $roleB = Role::create(['name' => 'Coordinatore B', 'guard_name' => 'web', 'position' => 1]);
        $roleB->syncPermissions(['work_orders.view', 'work_orders.assign']);

        $userA = User::factory()->create();
        $userA->assignRole($roleA);
        $userB = User::factory()->create();
        $userB->assignRole($roleB);

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'title' => 'Di B',
            'assigned_by_id' => $userB->id,
        ]);

        $this->actingAs($userA)->get(route('work-orders.index'))->assertDontSee('Di B');
    }

    public function test_reordering_the_hierarchy_changes_visibility_immediately(): void
    {
        $roleA = Role::create(['name' => 'Azione A', 'guard_name' => 'web', 'position' => 2]);
        $roleA->syncPermissions(['work_orders.view', 'work_orders.assign']);
        $roleB = Role::create(['name' => 'Azione B', 'guard_name' => 'web', 'position' => 1]);
        $roleB->syncPermissions(['work_orders.view', 'work_orders.assign']);

        $userA = User::factory()->create();
        $userA->assignRole($roleA);
        $userB = User::factory()->create();
        $userB->assignRole($roleB);

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'title' => 'Di B',
            'assigned_by_id' => $userB->id,
        ]);

        // A è più in alto: vede il lavoro di B.
        $this->actingAs($userA)->get(route('work-orders.index'))->assertSee('Di B');

        // Root inverte l'ordine dalla pagina "Azioni e permessi".
        $root = User::factory()->create(['role' => 'root']);
        $this->actingAs($root)->postJson(route('admin.roles.reorder'), [
            'order' => [$roleB->id, $roleA->id],
        ]);

        // Ora è B ad essere più in alto: A non vede più il lavoro di B.
        $this->actingAs($userA)->get(route('work-orders.index'))->assertDontSee('Di B');
    }

    /**
     * Lo scenario a 3 livelli discusso con l'utente: Junior vede solo il
     * proprio lavoro (nessun pulsante); Senior vede anche quello di Junior
     * e può completarlo; Coordinatore vede tutto e può fare qualunque cosa.
     */
    public function test_a_three_tier_hierarchy_works_as_expected(): void
    {
        $junior = Role::create(['name' => 'Tecnico Junior', 'guard_name' => 'web', 'position' => 1]);
        $junior->syncPermissions(['work_orders.view']);
        $senior = Role::create(['name' => 'Tecnico Senior', 'guard_name' => 'web', 'position' => 2]);
        $senior->syncPermissions(['work_orders.view', 'work_orders.complete']);
        $coordinatore = Role::create(['name' => 'Coordinatore', 'guard_name' => 'web', 'position' => 3]);
        $coordinatore->syncPermissions(['work_orders.view', 'work_orders.assign', 'work_orders.move_status', 'work_orders.complete']);

        $userJunior = User::factory()->create();
        $userJunior->assignRole($junior);
        $userSenior = User::factory()->create();
        $userSenior->assignRole($senior);
        $userCoordinatore = User::factory()->create();
        $userCoordinatore->assignRole($coordinatore);

        WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create([
            'title' => 'Lavoro del junior',
            'technician_id' => $userJunior->id,
            'status' => 'scheduled',
        ]);

        // Junior: vede il proprio, nessun pulsante d'azione.
        $this->actingAs($userJunior)->get(route('work-orders.index'))
            ->assertSee('Lavoro del junior')
            ->assertDontSee('Segna completato');

        // Senior: vede anche il lavoro del junior, ma non può completarlo
        // prima che qualcuno lo abbia avviato.
        $this->actingAs($userSenior)->get(route('work-orders.index'))
            ->assertSee('Lavoro del junior')
            ->assertDontSee('Segna completato');

        // Coordinatore: vede tutto e può avviare/modificare l'ordine, ma
        // la chiusura resta disponibile solo quando è in corso.
        $this->actingAs($userCoordinatore)->get(route('work-orders.index'))
            ->assertSee('Lavoro del junior')
            ->assertDontSee('Segna completato')
            ->assertSee('Assegna / Modifica');
    }

    // -- Vista calendario ---------------------------------------------------

    public function test_the_calendar_is_a_separate_page(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create();

        $this->actingAs($root)->get(route('work-orders.index'))
            ->assertOk()
            ->assertDontSee('id="workOrdersCalendar"', false);

        $this->actingAs($root)->get(route('work-orders.calendar'))
            ->assertOk()
            ->assertSee('id="workOrdersCalendar"', false);
    }

    public function test_a_work_order_without_a_ticket_can_be_deleted(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $workOrder = WorkOrder::factory()->create();

        $this->actingAs($root)->delete(route('work-orders.destroy', $workOrder))->assertRedirect(route('work-orders.index'));

        $this->assertModelMissing($workOrder);
    }

    public function test_a_closed_work_order_can_be_reopened_only_with_the_complete_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('work_orders.view', 'work_orders.move_status');
        $completed = WorkOrder::factory()->create(['technician_id' => $user->id, 'status' => 'completed']);
        $cancelled = WorkOrder::factory()->create(['technician_id' => $user->id, 'status' => 'cancelled']);

        $this->actingAs($user)->patch(route('work-orders.reopen', $cancelled))->assertForbidden();

        $user->givePermissionTo('work_orders.complete');
        $this->actingAs($user)->patch(route('work-orders.reopen', $cancelled))->assertRedirect();
        $this->actingAs($user)->patch(route('work-orders.reopen', $completed))->assertRedirect();

        $this->assertSame(['scheduled', 'scheduled'], [$completed->fresh()->status, $cancelled->fresh()->status]);
    }

    public function test_deleting_requires_the_delete_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $workOrder = WorkOrder::factory()->create(['technician_id' => $user->id]);

        $this->actingAs($user)->delete(route('work-orders.destroy', $workOrder))->assertForbidden();

        $this->assertModelExists($workOrder);
    }
}
