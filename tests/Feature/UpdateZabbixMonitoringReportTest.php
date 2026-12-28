<?php

namespace Tests\Feature;

use App\Actions\UpdateZabbixMonitoringReport;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Services\ZabbixNativePcReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

class UpdateZabbixMonitoringReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_the_existing_monthly_report_without_resetting_approval_fields(): void
    {
        $customer = Customer::factory()->create();
        $preparedBy = User::factory()->create();
        $approvedBy = User::factory()->create();

        $existing = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_by' => $approvedBy->id,
            'approved_at' => Carbon::parse('2026-09-10 10:00:00'),
            'content' => ['old' => true],
        ]);

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-01',
                'ip_dns' => '192.168.1.10',
                'habitual_user' => 'mario',
                'score' => 4,
                'updates' => ['status' => 'unknown'],
                'network' => ['status' => 'yellow', 'negotiated_speed' => '100 Mbps', 'detail' => 'Il link e coerente con il limite della scheda di rete installata.'],
                'active_unlocked_hours' => 40.0,
                'active_unlocked_hours_daily' => [
                    ['date' => '2026-09-17', 'hours' => 40.0, 'standby_hours' => 0.0, 'first_access' => '08:00', 'last_access' => '17:00'],
                ],
                'raw' => [
                    'metrics' => ['disk_free_percent' => 83.5, 'disk_free_gb' => 186.4, 'ram_used_percent' => 23.8, 'cpu_used_percent' => 19.0],
                    'activity' => ['daily_average' => 1.9, 'cycles' => 1],
                ],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
            $preparedBy,
        )->fresh();

        $this->assertTrue($report->is($existing));
        $this->assertSame('approved', $report->status);
        $this->assertSame($approvedBy->id, $report->approved_by);
        $this->assertSame($preparedBy->id, $report->prepared_by);
        $this->assertSame('zabbix_native_pc_report', $report->content['type']);
        $this->assertStringContainsString('Riepilogo PC', $report->html);
        $this->assertStringContainsString('Dati raccolti: 17/09/2026 - 17/09/2026', $report->html);
        $this->assertStringContainsString('Salute PC', $report->html);
        $this->assertStringContainsString('class="pie" aria-label="Distribuzione stato PC"', $report->html);
        // L'etichetta ora ha una posizione calcolata (left/top inline) sul
        // punto medio reale della fetta, non piu' coordinate CSS fisse -
        // qui l'unica fetta presente copre l'intera torta (un solo PC),
        // quindi il suo punto medio cade esattamente in basso al centro.
        $this->assertStringContainsString('class="pie-label pie-label-warning" style="left:50.00%;top:84.00%">100%</span>', $report->html);
        $this->assertStringContainsString('Ore acceso e sbloccato', $report->html);
        $this->assertStringContainsString('PC-01', $report->html);
        $this->assertStringContainsString('Dati non disponibili al momento della scansione', $report->html);
        $this->assertStringContainsString('class="v2-insight-popover"', $report->html);
        $this->assertStringContainsString('data-zn-popup-id="zn-0-score"', $report->html);
        $this->assertStringContainsString('<span class="score-value">4</span>', $report->html);
        $this->assertStringContainsString('<span class="score-stars" aria-hidden="true">★★★★</span>', $report->html);
        $this->assertStringContainsString('CPU media', $report->html);
        $this->assertStringContainsString('RAM media', $report->html);
        $this->assertStringContainsString('Disco libero', $report->html);
        $this->assertStringContainsString('83,5% (186,4 GB liberi)', $report->html);
        $this->assertStringContainsString('Giorno', $report->html);
        $this->assertStringContainsString('17/09/2026', $report->html);
        $this->assertStringNotContainsString('Assistente Zeniith', $report->html);
        $this->assertStringNotContainsString('IP/DNS', $report->html);
        $this->assertStringNotContainsString('DESCRIZIONE STATO', $report->html);
        $this->assertSame('zabbix_native', $report->source_data['source']);
    }

    public function test_it_does_not_overwrite_an_existing_report_when_zabbix_returns_zero_pcs(): void
    {
        $customer = Customer::factory()->create();

        $existing = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => [
                'totals' => ['pcs' => 22],
                'pcs' => [['technical_hostname' => 'PC-01']],
            ],
            'html' => '<div>report buono</div>',
        ]);

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 0],
            'pcs' => [],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Zabbix non ha restituito nessun PC');

        try {
            (new UpdateZabbixMonitoringReport($builder))->execute(
                $customer,
                Carbon::parse('2026-09-01'),
                Carbon::parse('2026-09-30'),
            );
        } finally {
            $existing->refresh();

            $this->assertSame(22, data_get($existing->content, 'totals.pcs'));
            $this->assertSame('<div>report buono</div>', $existing->html);
        }
    }

    public function test_it_renders_only_the_selected_report_columns(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-COLONNE',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green', 'negotiated_speed' => '1 Gbps'],
                'active_unlocked_hours' => 8.0,
                'active_unlocked_hours_daily' => [],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
            columns: ['pc', 'updates', 'hours'],
        )->fresh();

        $this->assertSame(['pc', 'updates', 'hours'], $report->content['columns']);
        $this->assertStringContainsString('<th style="width:33.3333%">Nome PC</th><th style="width:33.3333%">Aggiornamenti</th><th style="width:33.3333%">Ore acceso e sbloccato</th>', $report->html);
        $this->assertStringContainsString('PC-COLONNE', $report->html);
        $this->assertStringContainsString('Aggiornato', $report->html);
        $this->assertStringContainsString('8,0 h', $report->html);
        $this->assertStringNotContainsString('Velocita rete</th>', $report->html);
        $this->assertStringNotContainsString('Logout</th>', $report->html);
        $this->assertStringNotContainsString('Punteggio</th>', $report->html);
        $this->assertStringNotContainsString('data-zn-title="Scheda rete', $report->html);
        $this->assertStringNotContainsString('data-zn-title="Logout', $report->html);
    }

    /**
     * Bug reale corretto il 18/09/2026: la "media h/g" nel popup delle ore
     * veniva letta da raw.activity.daily_average (il vecchio dato del
     * trigger Zabbix), che può disallinearsi dal reale dettaglio
     * giornaliero dopo i fix di oggi. Deve invece essere calcolata dalla
     * STESSA lista active_unlocked_hours_daily mostrata nel popup.
     */
    public function test_hours_daily_average_is_computed_from_the_real_daily_breakdown_not_the_stale_trigger_value(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-02'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-MEDIA',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green', 'negotiated_speed' => '1 Gbps'],
                'active_unlocked_hours' => 15.0,
                'active_unlocked_hours_daily' => [
                    ['date' => '2026-09-01', 'hours' => 10.0, 'standby_hours' => 14.0],
                    ['date' => '2026-09-02', 'hours' => 20.0, 'standby_hours' => 4.0],
                ],
                // Valore volutamente diverso e vecchio: non deve essere usato.
                'raw' => ['metrics' => [], 'activity' => ['daily_average' => 999.9]],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        // Media reale (10+20)/2 = 15,0 h/g, non 999,9.
        $this->assertStringContainsString('15,0 h (media 15,0 h/g)', $report->html);
        $this->assertStringContainsString('Ore standby', $report->html);
        $this->assertStringContainsString('14,0 h', $report->html);
        $this->assertStringNotContainsString('999,9', $report->html);
    }

    public function test_zero_hours_without_daily_breakdown_are_marked_as_not_consolidated(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-21', 'to' => '2026-09-21'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-OGGI',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green', 'negotiated_speed' => '1 Gbps'],
                'active_unlocked_hours' => 0.0,
                'active_unlocked_hours_daily' => [],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-21'),
            Carbon::parse('2026-09-21'),
        )->fresh();

        $this->assertStringContainsString('0,0 h rilevate (giorno corrente non consolidato)', $report->html);
    }

    public function test_incomplete_daily_hours_are_marked_as_partial_in_the_main_table(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-20', 'to' => '2026-09-20'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-PARZIALE',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green', 'negotiated_speed' => '1 Gbps'],
                'active_unlocked_hours' => null,
                'active_unlocked_hours_daily' => [
                    ['date' => '2026-09-20', 'hours' => null, 'standby_hours' => null, 'first_access' => '09:45', 'last_access' => null],
                ],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-20'),
            Carbon::parse('2026-09-20'),
        )->fresh();

        $this->assertStringContainsString('Dato parziale / non consolidato', $report->html);
        $this->assertStringContainsString('09:45', $report->html);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "la tabella deve essere
     * uguale solo che nelle rispettive tabelle dove manca il tutto deve
     * esserci dati parziali o meno") - un PC con dati parziali usa le
     * STESSE colonne (Punteggio/Aggiornamenti/Rete/Ore) della tabella
     * principale, non una tabella diversa con meno informazioni; i dati
     * che SONO arrivati (es. un punteggio reale) restano visibili.
     */
    public function test_a_pc_with_partial_data_uses_the_same_columns_as_the_main_table(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-PARZIALE',
                'score' => 4,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'unknown'],
                'active_unlocked_hours' => null,
                'active_unlocked_hours_daily' => [],
                'data_quality' => ['status' => 'partial', 'label' => 'Dati parziali', 'reasons' => ['Ore attive non disponibili.'], 'reason_columns' => [['hours']]],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        $this->assertStringContainsString('PC con dati parziali o mancanti', $report->html);
        // Stesse intestazioni della tabella principale nella sezione parziali.
        $this->assertSame(2, substr_count($report->html, '>Punteggio</th>'));
        // Il punteggio reale (4) resta visibile anche se il PC e' "parziale".
        $this->assertStringContainsString('data-zn-popup-id="zn-incomplete-0-score"><span class="score-value">4</span>', $report->html);
        $this->assertStringContainsString('Dati parziali', $report->html);
    }

    public function test_a_pc_missing_data_for_a_deselected_column_is_not_marked_partial(): void
    {
        // Richiesto esplicitamente, 22/09/2026: un PC con "Ore attive non
        // disponibili" non deve finire tra i "dati parziali" se la colonna
        // Ore attive non è nemmeno selezionata per questo report - il
        // problema riguarda un dato che l'operatore ha scelto di non
        // mostrare, non l'intero PC.
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-SENZA-ORE',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green'],
                'active_unlocked_hours' => null,
                'active_unlocked_hours_daily' => [],
                'data_quality' => ['status' => 'partial', 'label' => 'Dati parziali', 'reasons' => ['Ore attive non disponibili.'], 'reason_columns' => [['hours']]],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
            columns: ['pc', 'score', 'updates', 'network'],
        )->fresh();

        $this->assertStringNotContainsString('PC con dati parziali o mancanti', $report->html);
        $this->assertStringContainsString('PC-SENZA-ORE', $report->html);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "sistemiamo i filtri che non
     * sono cliccabili" e ordinamento a 3 stati crescente/decrescente/
     * normale su Punteggio/Velocita rete/Ore) - ogni riga porta gli
     * attributi che il JS lato client usa per filtrare e ordinare, non
     * derivati da un ricalcolo separato che potrebbe disallinearsi dal
     * colore/testo mostrato.
     */
    public function test_pc_rows_carry_filter_and_sort_data_attributes(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 2],
            'pcs' => [
                [
                    'technical_hostname' => 'PC-VELOCE',
                    'score' => 5,
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'green', 'negotiated_speed' => '1,0 Gbps'],
                    'active_unlocked_hours' => 12.5,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
                [
                    'technical_hostname' => 'PC-LENTO',
                    'score' => 2,
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'red', 'negotiated_speed' => '100 Mbps'],
                    'active_unlocked_hours' => 3.0,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
            ],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        // PC-VELOCE: punteggio ok, rete >= 1 Gbps (non sotto la soglia).
        $this->assertStringContainsString('data-quality="ok"', $report->html);
        $this->assertStringContainsString('data-network-under-1gbps="0"', $report->html);
        // PC-LENTO: punteggio critico, rete sotto 1 Gbps.
        $this->assertStringContainsString('data-quality="critical"', $report->html);
        $this->assertStringContainsString('data-network-under-1gbps="1"', $report->html);
        // Valori numerici per l'ordinamento: 1000 Mbps e 100 Mbps, non le stringhe formattate.
        $this->assertStringContainsString('data-sort-value="1000"', $report->html);
        $this->assertStringContainsString('data-sort-value="100"', $report->html);
        $this->assertStringContainsString('data-sort-value="12.5"', $report->html);
        $this->assertStringContainsString('data-sort-value="3"', $report->html);
        // Il JS di ordinamento/filtro e' presente.
        $this->assertStringContainsString('makeSortable', $report->html);
        $this->assertStringContainsString('applyFilters', $report->html);
    }

    /**
     * Bug reale corretto il 18/09/2026 ("qui non dice a quanto può
     * andare la scheda di rete... in azione spiega sempre la stessa
     * cosa e non va per niente bene") - il popup rete deve mostrare la
     * capacità massima della scheda (non solo la velocità negoziata) e
     * l'azione deve cambiare davvero in base allo stato, non restare un
     * unico testo fisso indipendentemente dal colore.
     */
    public function test_the_network_popup_shows_the_adapter_max_speed_and_a_status_specific_action(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 3],
            'pcs' => [
                [
                    'technical_hostname' => 'PC-COERENTE',
                    'score' => 5,
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'green', 'negotiated_speed' => '1,0 Gbps', 'adapter_max_speed' => '1,0 Gbps', 'detail' => null],
                    'active_unlocked_hours' => 10.0,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
                [
                    'technical_hostname' => 'PC-COLLO-DI-BOTTIGLIA',
                    'score' => 4,
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'yellow', 'negotiated_speed' => '100 Mbps', 'adapter_max_speed' => '1,0 Gbps', 'detail' => 'La scheda supporta velocita superiori, ma il link effettivo e piu basso: verificare cavo, porta o switch.'],
                    'active_unlocked_hours' => 10.0,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
                [
                    'technical_hostname' => 'PC-CRITICO',
                    'score' => 2,
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'red', 'negotiated_speed' => '10 Mbps', 'adapter_max_speed' => '1,0 Gbps', 'detail' => null],
                    'active_unlocked_hours' => 10.0,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
            ],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        $this->assertStringContainsString('Velocità massima scheda:</strong> 1,0 Gbps', $report->html);
        $this->assertStringContainsString('In base ai dati della scansione più recente non emergono interventi specifici da pianificare.', $report->html);
        $this->assertStringContainsString('Se la scheda supporta velocità superiori, verificare cavo, porta o switch.', $report->html);
        $this->assertStringContainsString('Verificare urgentemente cavo, porta e switch: la velocità rilevata è molto sotto lo standard.', $report->html);
    }

    /**
     * Stesso bug del popup rete, ma per gli aggiornamenti Windows -
     * l'azione deve restare prudenziale su un PC già aggiornato, non lo
     * stesso invito a installare i critici mostrato anche quando non ce
     * ne sono.
     */
    public function test_the_updates_popup_action_varies_with_the_pending_updates_status(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-AGGIORNATO',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green', 'negotiated_speed' => '1,0 Gbps'],
                'active_unlocked_hours' => 10.0,
                'active_unlocked_hours_daily' => [],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        $this->assertStringContainsString('In base alla scansione più recente non emergono aggiornamenti in sospeso da pianificare.', $report->html);
        $this->assertStringNotContainsString('installare al più presto gli aggiornamenti critici', $report->html);
    }

    public function test_the_report_uses_prudential_wording_and_mentions_sampled_monitoring_data(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1],
            'pcs' => [[
                'technical_hostname' => 'PC-PRUDENZA',
                'score' => 5,
                'updates' => ['status' => 'green'],
                'network' => ['status' => 'green', 'negotiated_speed' => '1,0 Gbps', 'detail' => null],
                'active_unlocked_hours' => 8.0,
                'active_unlocked_hours_daily' => [],
                'raw' => ['metrics' => [], 'activity' => null],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        $this->assertStringContainsString('Senza evidenze critiche', $report->html);
        $this->assertStringContainsString('<span class="score-value">5</span>', $report->html);
        $this->assertStringContainsString('<span class="score-stars" aria-hidden="true">★★★★★</span>', $report->html);
        $this->assertStringContainsString('campioni raccolti dal monitoraggio', $report->html);
        $this->assertStringContainsString('non su una rilevazione continua di tutte le 24 ore', $report->html);
        $this->assertStringContainsString('Nei dati della scansione più recente non emergono evidenze di anomalia di rete; la valutazione resta limitata ai campioni ricevuti.', $report->html);
        $this->assertStringNotContainsString('Non risulta alcuna anomalia', $report->html);
        $this->assertStringNotContainsString('Non risulta necessaria alcuna azione', $report->html);
        $this->assertStringNotContainsString('Regolari', $report->html);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "nell'email mettiamo un html
     * diverso... fai un calcolo per capire che voto dare in generale...
     * poi sotto il riepilogo... poi una sintesi... poi il disclaimer") -
     * il corpo dell'email è un riepilogo breve DIVERSO dal report
     * completo: punteggio 0-100, lo stesso riquadro PC monitorati/
     * le categorie prudenziali, una sintesi testuale e un disclaimer -
     * mai la tabella PC per PC (quella resta solo nello ZIP allegato).
     */
    public function test_the_email_summary_shows_a_health_score_the_pc_counts_a_synthesis_and_a_disclaimer(): void
    {
        $customer = Customer::factory()->create();

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 2],
            'pcs' => [
                [
                    'technical_hostname' => 'PC-OK',
                    'score' => 5,
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'green', 'negotiated_speed' => '1,0 Gbps'],
                    'active_unlocked_hours' => 10.0,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
                [
                    'technical_hostname' => 'PC-CRITICO',
                    'score' => 1,
                    'updates' => ['status' => 'red'],
                    'network' => ['status' => 'red', 'negotiated_speed' => '10 Mbps'],
                    'active_unlocked_hours' => 3.0,
                    'active_unlocked_hours_daily' => [],
                    'raw' => ['metrics' => [], 'activity' => null],
                ],
            ],
        ]);

        $action = new UpdateZabbixMonitoringReport($builder);
        $report = $action->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        )->fresh();

        $summary = (string) $action->emailSummaryHtml($report);

        // Punteggio presente e nel range 0-100, PC per PC MAI nel corpo.
        $this->assertMatchesRegularExpression('/\d{1,3}<span[^>]*>\/100/', $summary);
        $this->assertStringNotContainsString('PC-OK', $summary);
        $this->assertStringNotContainsString('PC-CRITICO', $summary);
        $this->assertStringNotContainsString('health-table', $summary);
        // Lo stesso riquadro PC monitorati/categorie prudenziali -
        // stile solo inline (mai un blocco <style>, eliminato da molti
        // client email), quindi valore ed etichetta finiscono in <div>
        // separati invece delle classi CSS usate prima.
        $this->assertStringContainsString('>2</div>', $summary);
        $this->assertStringContainsString('>PC monitorati</div>', $summary);
        $this->assertStringContainsString('>Senza evidenze critiche</div>', $summary);
        $this->assertStringContainsString('>Da monitorare</div>', $summary);
        $this->assertStringContainsString('>Da verificare</div>', $summary);
        $this->assertStringContainsString('campioni raccolti dal monitoraggio', $summary);
        $this->assertStringNotContainsString('<style>', $summary);
        // Nome del prodotto (richiesto esplicitamente, 18/09/2026:
        // "rendiamoli più accattivanti come una cosa seria").
        $this->assertStringContainsString('Zeniith Digital Insight', $summary);
        $this->assertStringContainsString('src="cid:zeniith-logo.png"', $summary);
        $this->assertStringContainsString('alt="Zeniith"', $summary);
        $this->assertStringNotContainsString('>W</td>', $summary);
        // Sintesi con i numeri reali.
        $this->assertStringContainsString('Su 2 PC monitorati', $summary);
        $this->assertStringContainsString('richiede una verifica prioritaria', $summary);
        // Disclaimer piccolo, in fondo.
        $this->assertStringContainsString('scopo puramente informativo', $summary);
    }
}
