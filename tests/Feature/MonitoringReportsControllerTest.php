<?php

namespace Tests\Feature;

use App\Actions\UpdateZabbixMonitoringReport;
use App\Mail\MonitoringReportMail;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Support\MonitoringReportArchiver;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class MonitoringReportsControllerTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Il documento inviato viene archiviato nelle Cartelle del cliente
        // (richiesto esplicitamente, 18/09/2026) - stesso pattern di
        // CustomerFolderControllerTest: il disco è costruito con
        // Storage::build() su un root assoluto da config, Storage::fake()
        // non lo intercetta.
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-monitoring-reports-controller-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_a_user_with_monitoring_reports_view_can_open_the_report_index(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create(['name' => 'Cliente Zabbix']);
        MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 2]],
        ]);

        $this->actingAs($user)
            ->get(route('monitoring-reports.index', $customer))
            ->assertOk()
            ->assertSee('Report Zabbix')
            ->assertSee('09/2026')
            ->assertSee('Cliente Zabbix');
    }

    public function test_a_user_with_monitoring_reports_edit_can_generate_a_monthly_report(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.edit']);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 1], 'pcs' => []],
            'html' => '<h1>Report PC Zabbix</h1>',
        ]);

        $action = Mockery::mock(UpdateZabbixMonitoringReport::class);
        $action->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(fn (Customer $argument): bool => $argument->is($customer)),
                Mockery::on(fn ($date): bool => $date instanceof CarbonInterface && $date->isSameDay('2026-09-01')),
                Mockery::on(fn ($date): bool => $date instanceof CarbonInterface && $date->isSameDay('2026-09-30')),
                Mockery::on(fn (User $argument): bool => $argument->is($user)),
                ['pc', 'updates', 'hours'],
            )
            ->andReturn($report);
        $this->app->instance(UpdateZabbixMonitoringReport::class, $action);

        $this->actingAs($user)
            ->post(route('monitoring-reports.store', $customer), ['month' => '2026-09', 'columns' => ['pc', 'updates', 'hours']])
            ->assertRedirect(route('monitoring-reports.show', [$customer, $report]))
            ->assertSessionHas('status', 'Report Zabbix rigenerato.');
    }

    public function test_generate_report_shows_the_zabbix_empty_snapshot_error_without_success_message(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.edit']);
        $customer = Customer::factory()->create();

        $action = Mockery::mock(UpdateZabbixMonitoringReport::class);
        $action->shouldReceive('execute')
            ->once()
            ->andThrow(new \RuntimeException('Zabbix non ha restituito nessun PC: rigenerazione annullata per non sovrascrivere il report esistente.'));
        $this->app->instance(UpdateZabbixMonitoringReport::class, $action);

        $this->actingAs($user)
            ->post(route('monitoring-reports.store', $customer), ['month' => '2026-09', 'columns' => ['pc']])
            ->assertRedirect(route('monitoring-reports.index', $customer))
            ->assertSessionHas('status', 'Zabbix non ha restituito nessun PC: rigenerazione annullata per non sovrascrivere il report esistente.');
    }

    public function test_report_detail_shows_the_polished_pc_table(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => [
                'totals' => ['pcs' => 1],
                'pcs' => [[
                    'technical_hostname' => 'PC-01',
                    'habitual_user' => null,
                    'score' => 4,
                    'data_quality' => ['status' => 'complete', 'label' => 'Dati completi', 'reasons' => []],
                    'updates' => ['status' => 'unknown'],
                    'network' => ['status' => 'yellow', 'negotiated_speed' => '100 Mbps', 'detail' => 'Verificare cavo.'],
                    'active_unlocked_hours' => 744,
                ], [
                    'technical_hostname' => 'PC-PARZIALE',
                    'habitual_user' => null,
                    'score' => null,
                    'data_quality' => ['status' => 'partial', 'label' => 'Dati parziali', 'reasons' => ['Ore attive non disponibili.']],
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'unknown', 'negotiated_speed' => null, 'detail' => null],
                    'active_unlocked_hours' => null,
                ]],
            ],
            'html' => '<div class="zn-report"><h2>Riepilogo PC</h2><p>PC-01</p></div>',
        ]);

        $this->actingAs($user)
            ->get(route('monitoring-reports.show', [$customer, $report]))
            ->assertOk()
            ->assertSee('Anteprima report')
            ->assertSee('PC-01')
            ->assertSee('Dati non disponibili al momento della scansione')
            ->assertSee('Dato parziale')
            ->assertSee('PC con dati parziali o mancanti')
            ->assertSee('PC-PARZIALE')
            ->assertSee('Ore attive non disponibili.')
            ->assertDontSee('Anteprima HTML');
    }

    public function test_report_preview_renders_the_sendable_html(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 1], 'pcs' => []],
            'html' => '<div class="zn-report"><h2>Riepilogo PC</h2><table><tr><td>PC-01</td></tr></table></div>',
        ]);

        $this->actingAs($user)
            ->get(route('monitoring-reports.preview', [$customer, $report]))
            ->assertOk()
            ->assertSee('Chiudi anteprima')
            ->assertSee('Riepilogo PC')
            ->assertSee('PC-01');
    }

    public function test_a_user_with_approve_permission_can_approve_a_draft_report(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.approve']);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.approve', [$customer, $report]))
            ->assertRedirect(route('monitoring-reports.show', [$customer, $report]))
            ->assertSessionHas('status', 'Report approvato.');

        $report->refresh();
        $this->assertSame('approved', $report->status);
        $this->assertTrue($report->approved_by === $user->id);
        $this->assertNotNull($report->approved_at);
    }

    public function test_a_user_without_approve_permission_cannot_approve_a_report(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.approve', [$customer, $report]))
            ->assertForbidden();
    }

    public function test_a_user_with_send_permission_can_email_an_approved_report_to_selected_recipients(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create(['email' => 'cliente@example.com']);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            // L'html completo del report (con classi CSS in un blocco
            // <style>) non deve mai finire tale e quale nel corpo email
            // (bug reale, 22/09/2026: Gmail elimina il <style>, lasciando
            // testo grezzo senza colori né punteggio) - qui basta che sia
            // diverso da quanto emailSummaryHtml() genera, cosi' il test
            // fallisce se qualcuno rimette per errore l'html grezzo nel
            // corpo email.
            'html' => '<div class="zn-report"><style>.zn-report{color:red}</style><h2>Riepilogo PC</h2></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]), [
                'emails' => ['cliente@example.com'],
            ])
            ->assertRedirect(route('monitoring-reports.show', [$customer, $report]))
            ->assertSessionHas('status', 'Report inviato a cliente@example.com.');

        Mail::assertSent(MonitoringReportMail::class, function (MonitoringReportMail $mail) use ($report): bool {
            $summaryHtml = (string) $mail->summaryHtml;

            return $mail->hasTo('cliente@example.com')
                && $mail->report->is($report)
                && str_contains($summaryHtml, MonitoringReportMail::PRODUCT_NAME)
                && str_contains($summaryHtml, 'Riepilogo PC')
                && ! str_contains($summaryHtml, '<style>')
                && $summaryHtml !== $report->html;
        });

        $report->refresh();
        $this->assertSame('sent', $report->status);
        $this->assertSame($user->id, $report->sent_by);
        $this->assertNotNull($report->sent_at);
    }

    /**
     * Bug reale corretto il 18/09/2026 ("non deve essere sempre inclusa
     * devo selezionare io dove deve andare") - l'email principale NON è
     * automatica: se non viene spuntata, non riceve l'invio, anche se
     * configurata sul cliente.
     */
    public function test_the_primary_email_is_not_included_unless_explicitly_selected(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create([
            'email' => 'cliente@example.com',
            'audit_recipients' => 'amministrazione@cliente.it',
        ]);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]), [
                'emails' => ['amministrazione@cliente.it'],
            ])
            ->assertSessionHas('status', 'Report inviato a amministrazione@cliente.it.');

        Mail::assertSent(MonitoringReportMail::class, fn (MonitoringReportMail $mail): bool => $mail->hasTo('amministrazione@cliente.it') && ! $mail->hasTo('cliente@example.com'));

        $this->assertSame('amministrazione@cliente.it', $report->fresh()->sent_to);
    }

    public function test_a_sent_report_can_include_multiple_selected_recipients(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create([
            'email' => 'cliente@example.com',
            'audit_recipients' => 'amministrazione@cliente.it, ufficiotecnico@cliente.it',
        ]);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]), [
                'emails' => ['cliente@example.com', 'amministrazione@cliente.it'],
            ])
            ->assertSessionHas('status', 'Report inviato a cliente@example.com, amministrazione@cliente.it.');

        Mail::assertSent(MonitoringReportMail::class, fn (MonitoringReportMail $mail): bool => $mail->hasTo('cliente@example.com') && $mail->hasTo('amministrazione@cliente.it') && ! $mail->hasTo('ufficiotecnico@cliente.it'));

        $this->assertSame('cliente@example.com, amministrazione@cliente.it', $report->fresh()->sent_to);
    }

    /**
     * Bug di sicurezza latente da evitare: un indirizzo non presente
     * nell'elenco selezionabile del cliente (email principale + "Email
     * disponibili per il report") non deve mai poter essere aggiunto ai
     * destinatari manipolando il form.
     */
    public function test_emails_not_in_the_customer_whitelist_are_ignored(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create([
            'email' => 'cliente@example.com',
            'audit_recipients' => 'amministrazione@cliente.it',
        ]);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]), [
                'emails' => ['cliente@example.com', 'attacker@evil.com'],
            ])
            ->assertSessionHas('status', 'Report inviato a cliente@example.com.');

        Mail::assertSent(MonitoringReportMail::class, fn (MonitoringReportMail $mail): bool => ! $mail->hasTo('attacker@evil.com'));
    }

    public function test_sending_a_report_archives_it_in_the_customer_folders(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create(['email' => 'cliente@example.com']);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"><h2>Riepilogo PC</h2></div>',
        ]);

        $this->actingAs($user)->post(route('monitoring-reports.send', [$customer, $report]), [
            'emails' => ['cliente@example.com'],
        ]);

        $item = app(MonitoringReportArchiver::class)->findArchivedItem($report->fresh());
        $this->assertNotNull($item);
        $this->assertSame('Zeniith-Digital-Insight-2026-09.html', $item->name);
        $this->assertNull($report->fresh()->archive_error);

        $this->actingAs($user)
            ->get(route('monitoring-reports.show', [$customer, $report]))
            ->assertOk()
            ->assertSee('Cartelle · Report · PC · 2026');
    }

    public function test_a_report_cannot_be_sent_before_it_is_approved(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create(['email' => 'cliente@example.com']);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]))
            ->assertSessionHas('status', 'Approva il report prima di inviarlo.');

        Mail::assertNothingSent();
        $this->assertSame('draft', $report->fresh()->status);
    }

    public function test_a_report_cannot_be_sent_when_the_customer_has_no_recipients_at_all(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create(['email' => null]);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]), [
                'emails' => ['cliente@example.com'],
            ])
            ->assertSessionHas('status', 'Seleziona almeno un destinatario prima di inviare.');

        Mail::assertNothingSent();
        $this->assertSame('approved', $report->fresh()->status);
    }

    public function test_a_report_cannot_be_sent_when_no_recipient_is_selected(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.send']);
        $customer = Customer::factory()->create(['email' => 'cliente@example.com']);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'content' => ['totals' => ['pcs' => 0], 'pcs' => []],
            'html' => '<div class="zn-report"></div>',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring-reports.send', [$customer, $report]))
            ->assertSessionHas('status', 'Seleziona almeno un destinatario prima di inviare.');

        Mail::assertNothingSent();
        $this->assertSame('approved', $report->fresh()->status);
    }

    public function test_client_page_links_to_zabbix_reports_for_authorized_users(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['clients.view', 'monitoring_reports.view']);
        $customer = Customer::factory()->create();

        $this->actingAs($user)
            ->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee('Report Zabbix');
    }
}
