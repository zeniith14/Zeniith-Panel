<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\TeamMemberInvite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UsersControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_root_user_cannot_access_user_management(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_root_can_open_the_user_management_page(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        User::factory()->create(['role' => 'user']);

        $this->actingAs($root)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Gestione utenti')
            ->assertSee('Tecnico');
    }

    /**
     * Regressione: i modali "Permessi di ..." (uno per utente) devono
     * rendere DOPO la chiusura della tabella (</tbody>), non come fratelli
     * di <tr> dentro <tbody> - un <div> lì è HTML non valido, il browser lo
     * sposta da solo fuori dalla tabella (foster parenting) e questo
     * mandava in confusione a random il bottone "Modifica" di ogni riga.
     */
    public function test_permission_modals_render_outside_the_table_body(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        User::factory()->create(['name' => 'Utente Di Prova', 'role' => 'user']);

        $html = $this->actingAs($root)->get(route('admin.users.index'))->getContent();

        $tbodyClosePosition = strpos($html, '</tbody>');
        $firstModalPosition = strpos($html, 'Permessi di');

        $this->assertNotFalse($tbodyClosePosition);
        $this->assertNotFalse($firstModalPosition);
        $this->assertGreaterThan($tbodyClosePosition, $firstModalPosition);
    }

    public function test_root_can_assign_azioni_to_a_user(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $target = User::factory()->create(['role' => 'user']);
        $tecnico = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $pm = Role::create(['name' => 'Project Manager', 'guard_name' => 'web']);

        // Le checkbox HTML mandano sempre stringhe, mai interi veri (es.
        // "2", non 2): lo replichiamo qui per non nascondere un bug che si
        // vedrebbe solo con un vero invio da browser.
        $response = $this->actingAs($root)->patch(route('admin.users.update-role', $target), [
            'azioni' => [(string) $tecnico->id, (string) $pm->id],
        ]);

        $response->assertRedirect();
        $target->refresh();
        $this->assertFalse($target->isRoot());
        $this->assertTrue($target->hasRole('Tecnico'));
        $this->assertTrue($target->hasRole('Project Manager'));
    }

    public function test_root_can_promote_a_user_to_root(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $target = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($root)->patch(route('admin.users.update-role', $target), [
            'root' => '1',
        ]);

        $response->assertRedirect();
        $this->assertTrue($target->refresh()->isRoot());
    }

    public function test_last_root_cannot_demote_itself(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($root)->patch(route('admin.users.update-role', $root), [
            'root' => '0',
        ]);

        $response->assertSessionHasErrors('root');
        $this->assertTrue($root->refresh()->isRoot());
    }

    public function test_a_root_can_demote_itself_if_another_root_exists(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($root)->patch(route('admin.users.update-role', $root), [
            'root' => '0',
        ]);

        $response->assertRedirect();
        $this->assertFalse($root->refresh()->isRoot());
    }

    public function test_non_root_cannot_invite_a_team_member(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->post(route('admin.users.store'), [
            'name' => 'Mario Rossi',
            'email' => 'mario@esempio.it',
        ])->assertForbidden();
    }

    public function test_root_can_invite_a_new_team_member_with_azioni(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $tecnico = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);

        $response = $this->actingAs($root)->post(route('admin.users.store'), [
            'name' => 'Mario Rossi',
            'email' => 'mario@esempio.it',
            'azioni' => [(string) $tecnico->id],
        ]);

        $response->assertRedirect();
        $invited = User::where('email', 'mario@esempio.it')->firstOrFail();
        $this->assertFalse($invited->isRoot());
        $this->assertTrue($invited->hasRole('Tecnico'));
        $this->assertTrue($invited->hasPendingInvite());
        $this->assertNull($invited->email_verified_at);
        Notification::assertSentTo($invited, TeamMemberInvite::class);
    }

    public function test_root_can_invite_a_new_root_team_member(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)->post(route('admin.users.store'), [
            'name' => 'Nuovo Root',
            'email' => 'nuovoroot@esempio.it',
            'root' => '1',
        ])->assertRedirect();

        $invited = User::where('email', 'nuovoroot@esempio.it')->firstOrFail();
        $this->assertTrue($invited->isRoot());
    }

    public function test_inviting_with_an_email_already_in_use_fails_validation(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $existing = User::factory()->create();

        $this->actingAs($root)->post(route('admin.users.store'), [
            'name' => 'Duplicato',
            'email' => $existing->email,
        ])->assertSessionHasErrors('email');
    }

    public function test_root_can_resend_a_pending_invite(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $invited = User::factory()->create();
        $invited->issueInviteToken();

        Notification::fake(); // resetta il conteggio dell'invito iniziale

        $this->actingAs($root)->post(route('admin.users.resend-invite', $invited))
            ->assertRedirect();

        Notification::assertSentTo($invited, TeamMemberInvite::class);
    }

    public function test_cannot_resend_an_invite_for_an_already_active_account(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $active = User::factory()->create();

        $this->actingAs($root)->post(route('admin.users.resend-invite', $active))
            ->assertNotFound();
    }

    public function test_root_can_delete_another_user(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $target = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($root)->delete(route('admin.users.destroy', $target));

        $response->assertRedirect();
        $response->assertSessionHas('status', "Utente {$target->name} eliminato.");
        $this->assertModelMissing($target);
    }

    public function test_non_root_cannot_delete_a_user(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $target = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->delete(route('admin.users.destroy', $target))
            ->assertForbidden();

        $this->assertModelExists($target);
    }

    public function test_root_cannot_delete_its_own_account_from_user_management(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($root)->delete(route('admin.users.destroy', $root));

        $response->assertRedirect();
        $response->assertSessionHasErrors('user');
        $this->assertModelExists($root);
    }
}
