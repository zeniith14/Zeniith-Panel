<?php

namespace App\Actions;

use App\Mail\MonitoringReportMail;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Services\ZabbixNativePcReportBuilder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class UpdateZabbixMonitoringReport
{
    public function __construct(private readonly ZabbixNativePcReportBuilder $builder) {}

    /**
     * @param  list<string>|null  $columns
     */
    public function execute(Customer $customer, CarbonInterface $from, CarbonInterface $to, ?User $preparedBy = null, ?array $columns = null): MonitoringReport
    {
        return DB::transaction(function () use ($customer, $from, $to, $preparedBy, $columns): MonitoringReport {
            $report = MonitoringReport::query()
                ->where('customer_id', $customer->id)
                ->whereDate('period_start', $from->toDateString())
                ->first() ?? new MonitoringReport([
                    'customer_id' => $customer->id,
                    'period_start' => $from->toDateString(),
                ]);

            if ($report->exists && $report->sent_at !== null) {
                return $report;
            }

            $snapshot = $this->builder->build($customer->fresh('sites'), $from, $to);
            $selectedColumns = $this->normalizeColumns($columns);

            if ($report->exists
                && (int) data_get($report->content, 'totals.pcs', 0) > 0
                && (int) data_get($snapshot, 'totals.pcs', 0) === 0) {
                throw new \RuntimeException('Zabbix non ha restituito nessun PC: rigenerazione annullata per non sovrascrivere il report esistente.');
            }

            $report->fill([
                'period_end' => $to->toDateString(),
                'status' => $report->status ?: 'draft',
                'content' => [
                    'type' => 'zabbix_native_pc_report',
                    'title' => 'Report PC',
                    'period' => $snapshot['period'],
                    'totals' => $snapshot['totals'],
                    'columns' => $selectedColumns,
                    'pcs' => $snapshot['pcs'],
                ],
                'source_data' => [
                    'source' => 'zabbix_native',
                    'generated_at' => now()->toIso8601String(),
                    'columns' => $selectedColumns,
                    'snapshot' => $snapshot,
                ],
                'html' => $this->html($snapshot, $selectedColumns)->toHtml(),
                'prepared_by' => $preparedBy?->id ?? $report->prepared_by,
                'prepared_at' => now(),
            ]);

            $report->save();

            return $report;
        });
    }

    /**
     * @param  array{period: array{from: string, to: string}, pcs: list<array<string, mixed>>, totals: array<string, int>}  $snapshot
     */
    private function html(array $snapshot, ?array $columns = null): HtmlString
    {
        $columns = $this->normalizeColumns($columns);
        $pcs = collect($snapshot['pcs']);
        ['total' => $total, 'normal' => $normal, 'good' => $good, 'critical' => $critical, 'unknown' => $unknown] = $this->pcStatusCounts($pcs);
        $regular = $normal;
        $toMonitor = $good;
        $toVerify = $critical;
        $normalSlice = $this->slicePercent($normal, $total);
        $goodSlice = $this->slicePercent($normal + $good, $total);
        $criticalSlice = $this->slicePercent($normal + $good + $critical, $total);
        $normalPercent = $this->chartPercent($normal, $total);
        $goodPercent = $this->chartPercent($good, $total);
        $criticalPercent = $this->chartPercent($critical, $total);
        $unknownPercent = $this->chartPercent($unknown, $total);
        $periodLabel = 'Dati raccolti: '.$this->collectedDataPeriodLabel($snapshot);

        // Stesse colonne per entrambe le tabelle (richiesto esplicitamente,
        // 18/09/2026: "la tabella deve essere uguale solo che nelle
        // rispettive tabelle dove manca il tutto deve esserci dati
        // parziali o meno") - un PC "parziale" può comunque avere un dato
        // REALE per alcune colonne (es. rete ok ma ore mancanti): prima
        // spariva del tutto dalla tabella con punteggio/logout, ora usa la
        // stessa riga di sempre, con solo una nota sotto il nome quando i
        // dati sono incompleti.
        $popups = [];
        $completePcs = collect($snapshot['pcs'])
            ->reject(fn (array $pc): bool => $this->isPartialForColumns($pc, $columns))
            ->values();
        $incompletePcs = collect($snapshot['pcs'])
            ->filter(fn (array $pc): bool => $this->isPartialForColumns($pc, $columns))
            ->values();
        $rows = $completePcs
            ->map(function (array $pc, int $index) use (&$popups, $columns): string {
                return $this->pcRow($pc, 'zn-'.$index, $popups, $columns);
            })
            ->implode('');
        $incompleteRows = $incompletePcs
            ->map(function (array $pc, int $index) use (&$popups, $columns): string {
                return $this->pcRow($pc, 'zn-incomplete-'.$index, $popups, $columns);
            })
            ->implode('');
        $incompleteTable = $incompleteRows !== ''
            ? '<p class="health-title">• PC con dati parziali o mancanti ('.e((string) $incompletePcs->count()).')</p>'
                .'<p class="health-summary">Separati dal report principale perché il monitoraggio non ha raccolto tutti i dati necessari.</p>'
                .'<div class="table-scroll"><table class="health-table"><thead><tr>'.$this->tableHeaders($columns).'</tr></thead><tbody>'
                .$incompleteRows
                .'</tbody></table></div>'
            : '';
        $popupHtml = implode('', $popups);
        // Confini di ciascuna fetta sulla torta (stessi valori cumulativi
        // usati nel conic-gradient sopra) - servono a calcolare il punto
        // medio reale di ogni fetta, non una posizione fissa (bug reale,
        // 22/09/2026: "i numeri stanno messi a caso" - le etichette
        // avevano coordinate CSS fisse pensate per una distribuzione
        // tipica, quindi finivano fuori posto ogni volta che le fette
        // reali erano diverse, es. una fetta piccola con solo due colori
        // presenti).
        $chartLabels = $this->chartLabel('ok', $normal, $normalPercent, 0.0, (float) $normalSlice)
            .$this->chartLabel('warning', $good, $goodPercent, (float) $normalSlice, (float) $goodSlice)
            .$this->chartLabel('critical', $critical, $criticalPercent, (float) $goodSlice, (float) $criticalSlice)
            .$this->chartLabel('muted', $unknown, $unknownPercent, (float) $criticalSlice, 100.0);

        return new HtmlString(
            '<style>'
            .'.zn-report{font-family:Arial,sans-serif;color:#06163a;background:#fff;padding:16px 22px;max-width:1320px;margin:0 auto;box-sizing:border-box;--brand-primary:#0f6fa7}.zn-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.zn-eyebrow,.v2-eyebrow{font-size:10.5px;color:#25446d}.zn-title{margin:0 0 8px;color:#00509d;font-size:18px}.zn-title-period{display:inline-block;margin-left:8px;color:#4a6082;font-size:11.5px;font-weight:700;vertical-align:middle}.zn-rule{border:0;border-top:1px solid #dce5f2;margin:6px 0 12px}.summary-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin:8px 0 18px}.summary-card{border-radius:5px;padding:9px 10px;text-align:center;font-weight:700}.summary-card strong{display:block;font-size:22px;line-height:1;color:#00509d}.summary-card span{display:block;margin-top:5px;font-size:9.5px;text-transform:uppercase;letter-spacing:.035em}.summary-blue{background:#eaf1fb}.summary-green{background:#e7f6ed}.summary-yellow{background:#fff3d6}.summary-red{background:#fde3e0}.summary-gray{background:#ecf0f6}.status-panel{border:1px solid #d6e2f2;border-radius:7px;padding:10px 12px;margin-bottom:24px}.legend{display:flex;flex-wrap:wrap;gap:8px 10px;align-items:center;font-size:10.5px;color:#173b67}.legend i{display:inline-block;width:7px;height:7px;margin-right:3px}.pie-wrap{display:flex;align-items:center;justify-content:center;padding:6px 0 2px}.pie{position:relative;width:118px;height:118px;border-radius:50%;background:conic-gradient(#1aa34a 0 '.$normalSlice.'%,#f2ad00 '.$normalSlice.'% '.$goodSlice.'%,#b91c1c '.$goodSlice.'% '.$criticalSlice.'%,#d8dde8 '.$criticalSlice.'% 100%);box-shadow:0 10px 24px rgba(15,42,94,.13),inset 0 0 0 2px rgba(255,255,255,.85);overflow:hidden}.pie-label{position:absolute;z-index:2;color:#fff;font-size:11px;font-weight:900;line-height:1;text-shadow:0 1px 3px rgba(0,0,0,.42);transform:translate(-50%,-50%)}.detail-head{display:flex;justify-content:space-between;align-items:center;margin-top:4px}.health-title{font-weight:700;margin:14px 0 7px}.health-summary{font-size:11px;font-weight:700;color:#4a6082}.filters{display:flex;flex-wrap:wrap;gap:6px;margin:9px 0}.filters input{border:1px solid #d6e2f2;border-radius:7px;padding:6px 9px;font-size:11px;min-width:220px}.pill{border:1px solid #d6e2f2;border-radius:999px;padding:6px 11px;font-size:10.5px;font-weight:700;background:#fff}.pill.active{background:#0f6fa7;color:#fff;border-color:#0f6fa7}.table-scroll{border:1px solid #cbd8ea;border-radius:6px;overflow:hidden}.health-table{width:100%;border-collapse:separate;border-spacing:0;table-layout:fixed;font-size:10.2px;line-height:1.2}.health-table th{background:#0f6fa7;color:#fff;text-align:left;padding:6px 6px;border-right:1px solid #d6e2f2}.health-table th:first-child{border-top-left-radius:6px}.health-table th:last-child{border-top-right-radius:6px;border-right:0}.health-table th{text-align:left}.health-table th:nth-child(2){text-align:center}.health-table td{border-top:1px solid #d1dceb;border-right:1px solid #d1dceb;padding:5px 6px;vertical-align:top;font-weight:700;word-break:break-word}.health-table td:last-child{border-right:0}.health-table tr:first-child td{border-top:0}.health-table tr:nth-child(even) td{background:#f4f7fb}.health-table small{font-size:9.5px;font-weight:400;color:#264365}.zn-detail-link,.v2-cell-detail-btn{border:0;background:transparent;color:#00509d;font:inherit;font-weight:700;cursor:pointer;padding:0;text-decoration:underline;text-underline-offset:2px}.score-cell{padding:0!important;text-align:center;vertical-align:middle!important}.score-button{display:flex;width:100%;height:100%;min-height:31px;color:inherit!important;text-decoration:none!important;font-size:14px;line-height:1;align-items:center;justify-content:center;gap:5px}.score-value{font-size:15px;font-weight:800}.score-stars{color:#ffe082;font-size:11px;letter-spacing:1px;text-shadow:0 1px 1px rgba(0,0,0,.22);white-space:nowrap}.click-cell{padding:0!important;vertical-align:stretch!important}.cell-button{display:block;width:100%;min-height:31px;padding:5px 6px;color:inherit!important;text-align:left;text-decoration:none!important}.score-cell.cell-ok{background:#15803d!important;color:#fff}.score-cell.cell-warning{background:#f2a51a!important;color:#fff}.score-cell.cell-critical{background:#b42318!important;color:#fff}.score-cell.cell-muted{background:#d8dde8!important;color:#26324a}.v2-insight-popover{position:fixed;z-index:80;width:min(420px,calc(100vw - 32px));border:1px solid #cbd8ea;border-radius:14px;background:#fff;padding:16px 18px 18px;box-shadow:0 18px 55px rgba(15,42,94,.25)}.v2-insight-popover h3{margin:0 24px 6px 0;color:#171a2b;font-size:14px}.v2-insight-popover p{margin:5px 0;font-size:12px;line-height:1.4}.v2-insight-status{display:inline-block;margin:2px 0 8px;padding:2px 9px;border-radius:100px;font-size:10px;font-weight:700;letter-spacing:.02em;text-transform:uppercase}.v2-insight-status-ok{background:#e3f5ea;color:#1b7a43}.v2-insight-status-warning{background:#fdf1d8;color:#92620a}.v2-insight-status-critical{background:#fbe4e1;color:#a3241f}.v2-insight-status-info{background:#e8edf9;color:#2a4a9e}.v2-insight-close{position:absolute;top:7px;right:10px;border:0;background:transparent;color:#64748b;cursor:pointer;font-size:24px;line-height:1}.zn-template{display:none}.mini-table{width:100%;margin-top:10px;border-collapse:separate;border-spacing:0;font-size:11px}.mini-table th{background:#0f6fa7;color:#fff;padding:7px;border-right:1px solid #d6e2f2;text-align:left}.mini-table th:first-child{border-top-left-radius:5px}.mini-table th:last-child{border-top-right-radius:5px;border-right:0}.mini-table td{border-top:1px solid #cbd8ea;border-right:1px solid #cbd8ea;padding:7px;background:#fff;font-weight:700}.mini-table td:last-child{border-right:0}.zn-badge-mini{display:inline-block;border-radius:999px;padding:3px 8px;font-size:9px;text-transform:uppercase;letter-spacing:.04em}.cell-ok{background:#e6f6ed!important;color:#006b35}.cell-warning{background:#fff2cc!important;color:#946000}.cell-critical{background:#fde2e2!important;color:#a01818}.cell-muted{background:#eceff5!important;color:#33466b}.cell-info{background:#e8edf9!important;color:#2a4a9e}@media screen and (max-width:900px){.summary-grid{grid-template-columns:1fr 1fr}.zn-report{padding:16px;max-width:none}.health-table{min-width:920px}.table-scroll{overflow-x:auto}}'
            .'.status-panel{display:grid;grid-template-columns:minmax(0,1fr) 150px;grid-template-areas:"title pie" "rule pie" "legend pie" "note pie";column-gap:22px;align-items:center}.status-panel>.zn-title{grid-area:title;margin:0;font-size:17px}.status-panel>.zn-rule{grid-area:rule;margin:5px 0 8px}.status-panel>.legend{grid-area:legend}.status-panel>.health-summary{grid-area:note;margin:8px 0 0}.status-panel>.pie-wrap{grid-area:pie;align-self:center}.detail-head{margin-top:0}.detail-head+.zn-rule{margin-bottom:8px}.health-title{margin-top:10px}.summary-grid+.status-panel{margin-top:0}@media screen and (max-width:900px){.status-panel{display:block}.status-panel>.pie-wrap{padding-top:8px}}'
            // Animazioni d'ingresso (richiesto esplicitamente, 18/09/2026:
            // "il report html deve essere animato") - lo stato di PARTENZA
            // invisibile vive SOLO dentro @keyframes, mai come regola CSS
            // statica: se un client email (es. Outlook desktop) ignora le
            // animazioni, l'elemento resta sulla sua opacità normale (1),
            // mai bloccato invisibile. Sfalsate per sezione così il report
            // "si compone" invece di comparire tutto insieme.
            .'@media(prefers-reduced-motion:no-preference){@keyframes znFadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}@keyframes wfStarGlow{0%,100%{filter:brightness(1);transform:translateY(0)}50%{filter:brightness(1.22);transform:translateY(-1px)}}@keyframes wfDonutIn{from{opacity:0;transform:rotate(-24deg) scale(.82)}to{opacity:1;transform:rotate(0) scale(1)}}@keyframes wfLabelPop{from{opacity:0;transform:translate(-50%,-50%) scale(.78)}to{opacity:1;transform:translate(-50%,-50%) scale(1)}}.zn-head,.status-panel,.detail-head,.table-scroll,.summary-card{animation:znFadeUp .5s cubic-bezier(.16,.84,.44,1) both}.zn-head{animation-delay:.02s}.summary-card:nth-child(1){animation-delay:.08s}.summary-card:nth-child(2){animation-delay:.14s}.summary-card:nth-child(3){animation-delay:.2s}.summary-card:nth-child(4){animation-delay:.26s}.summary-card:nth-child(5){animation-delay:.32s}.status-panel{animation-delay:.3s}.detail-head{animation-delay:.4s}.table-scroll{animation-delay:.46s}.pie{animation:wfDonutIn .75s cubic-bezier(.16,.84,.44,1) .45s both}.pie-label{animation:wfLabelPop .3s ease .9s both}.score-cell.cell-ok .score-stars{display:inline-block;animation:wfStarGlow 2.4s ease-in-out infinite}.health-table tbody tr{animation:znFadeUp .4s ease both}.health-table tbody tr:nth-child(1){animation-delay:.5s}.health-table tbody tr:nth-child(2){animation-delay:.53s}.health-table tbody tr:nth-child(3){animation-delay:.56s}.health-table tbody tr:nth-child(4){animation-delay:.59s}.health-table tbody tr:nth-child(5){animation-delay:.62s}.health-table tbody tr:nth-child(n+6){animation-delay:.65s}}'
            // Apertura/chiusura popover con una transizione morbida invece
            // di un semplice scatto tra "hidden" e "visibile" - lo stato
            // .is-open lo aggiunge il JS, non è mai il default statico.
            .'.v2-insight-popover{transition:opacity .16s ease,transform .16s ease;opacity:0;transform:translateY(6px) scale(.98)}.v2-insight-popover.is-open{opacity:1;transform:translateY(0) scale(1)}'
            // Pulsante "Stampa PDF" (richiesto esplicitamente, 18/09/2026:
            // "in basso... deve essere bello e sistemato") - usa la stampa
            // nativa del browser (nessuna libreria PDF lato server: il
            // documento è già lo stesso HTML autosufficiente visto a
            // schermo, quindi il PDF risulta identico invece di una
            // versione ricostruita con un motore di rendering diverso).
            .'.zn-print-actions{display:flex;justify-content:center;margin-top:30px}.zn-print-button{display:inline-flex;align-items:center;gap:8px;border:0;border-radius:10px;background:#0f6fa7;color:#fff;font:inherit;font-weight:700;font-size:13px;padding:11px 22px;cursor:pointer;box-shadow:0 8px 20px rgba(15,111,167,.25)}.zn-print-button:hover{background:#0c5c8c}'
            // In stampa: via i controlli interattivi (filtri, pulsante,
            // popover), tabella mai tagliata dallo scroll orizzontale né
            // spezzata a metà riga tra una pagina e l'altra, animazioni
            // disattivate (altrimenti una riga potrebbe restare "a metà
            // animazione" nell'istante in cui il browser genera il PDF).
            .'@media print{html,body{margin:0!important;padding:0!important;width:auto!important;background:#fff!important}.preview-shell{min-height:auto!important;padding:0!important;background:#fff!important}.filters,.zn-print-actions,.v2-insight-popover{display:none!important}.zn-report{padding:8mm 10mm!important;width:100%!important;max-width:100%!important;box-sizing:border-box;background:#fff!important}.zn-head{gap:8px!important}.zn-title{font-size:16px!important;margin-bottom:8px!important}.zn-rule{margin:6px 0 12px!important}.status-panel{padding:10px 12px!important;margin-bottom:16px!important;border-radius:0!important}.legend{display:block!important;font-size:9px!important;line-height:1.35!important}.legend span{display:inline-block!important;margin-right:8px!important}.summary-grid{display:grid!important;grid-template-columns:repeat(5,1fr)!important;gap:4px!important;margin:8px 0 12px!important}.summary-card{border-radius:0!important;padding:7px 5px!important}.summary-card strong{font-size:18px!important}.summary-card span{font-size:8px!important}.table-scroll{overflow:visible!important;border:0!important;border-radius:0!important;width:100%!important;max-width:100%!important}.health-table{border-collapse:collapse!important;border-spacing:0!important;table-layout:fixed!important;font-size:8.4px!important;line-height:1.18!important;width:100%!important;max-width:100%!important;min-width:0!important}.health-table thead{display:table-header-group}.health-table tr{break-inside:avoid;page-break-inside:avoid}.health-table th,.health-table td{box-sizing:border-box!important;padding:3.5px 4px!important;border:0.4pt solid #9fb0c7!important;overflow-wrap:anywhere!important;word-break:normal!important}.health-table th{background:#0f6fa7!important;color:#fff!important}.score-button{min-height:auto!important;font-size:11px!important;line-height:1.2!important;padding:2px!important}.cell-button{min-height:auto!important;padding:3.5px 4px!important}.health-table small{font-size:7.6px!important;line-height:1.15!important}.status-panel,.summary-card,.detail-head,.zn-head{break-inside:avoid;page-break-inside:avoid}.pie{width:96px!important;height:96px!important}.pie-label{font-size:8px!important}.pie-wrap{padding:5px 0!important}*{animation:none!important;transition:none!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}}'
            .'@page{size:A4 landscape;margin:0}'
            .'</style>'
            .'<div class="zn-report">'
            .'<div class="zn-head"><div><h2 class="zn-title">Riepilogo PC <span class="zn-title-period">'.e($periodLabel).'</span></h2><hr class="zn-rule"></div><span class="zn-eyebrow">Composizione tecnica del parco monitorato</span></div>'
            .'<div class="summary-grid">'
            .'<div class="summary-card summary-blue"><strong>'.e((string) $total).'</strong><span>PC monitorati</span></div>'
            .'<div class="summary-card summary-green"><strong>'.e((string) $normal).'</strong><span>Senza evidenze critiche</span></div>'
            .'<div class="summary-card summary-yellow"><strong>'.e((string) $good).'</strong><span>Da monitorare</span></div>'
            .'<div class="summary-card summary-red"><strong>'.e((string) $critical).'</strong><span>Da verificare</span></div>'
            .'<div class="summary-card summary-gray"><strong>'.e((string) $unknown).'</strong><span>Dati insufficienti</span></div>'
            .'</div>'
            .'<section class="status-panel"><h2 class="zn-title">Stato dei PC</h2><hr class="zn-rule"><div class="legend"><span><i style="background:#1aa34a"></i>Senza evidenze critiche ('.e((string) $normal).')</span><span><i style="background:#f2ad00"></i>Da monitorare ('.e((string) $good).')</span><span><i style="background:#b91c1c"></i>Da verificare ('.e((string) $critical).')</span><span><i style="background:#d8dde8"></i>Dati insufficienti ('.e((string) $unknown).')</span><span>Totale: '.e((string) $total).' PC</span></div><p class="health-summary">Nota: le valutazioni sono basate sui dati disponibili e sui campioni raccolti dal monitoraggio, non su una rilevazione continua di tutte le 24 ore.</p><div class="pie-wrap"><div class="pie" aria-label="Distribuzione stato PC">'.$chartLabels.'</div></div></section>'
            .'<div class="detail-head"><h2 class="zn-title">Dettagli tecnici</h2><span class="zn-eyebrow">Approfondimento operativo</span></div><hr class="zn-rule">'
            .'<p class="health-title">• Salute PC ('.e((string) $total).')</p>'
            .'<p class="health-summary">'.e((string) $total).' PC totali · '.e((string) $toVerify).' da verificare · '.e((string) $toMonitor).' da monitorare · '.e((string) $regular).' senza evidenze critiche nei dati raccolti</p>'
            .'<div class="filters"><input type="text" placeholder="Cerca per nome, stato, note..."><span class="pill active">Tutti</span><span class="pill">Da verificare</span><span class="pill">Da monitorare</span><span class="pill">Senza evidenze critiche</span><span class="pill">Dati non disponibili</span><span class="pill">Con note attive</span><span class="pill">Rete sotto 1 Gbps</span></div>'
            .'<div class="table-scroll"><table class="health-table"><thead><tr>'.$this->tableHeaders($columns).'</tr></thead><tbody>'
            .($rows !== '' ? $rows : '<tr><td colspan="'.e((string) count($columns)).'">Nessun PC trovato nei dati Zabbix del periodo.</td></tr>')
            .'</tbody></table></div>'.$incompleteTable
            .'<div class="zn-print-actions"><button type="button" class="zn-print-button" data-zn-print><svg viewBox="0 0 24 24" fill="none" width="16" height="16"><path d="M7 8V3h10v5M7 17h10v4H7v-4Zm-3 0H3a1 1 0 0 1-1-1v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a1 1 0 0 1-1 1h-1" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>Stampa PDF</button></div>'
            .$popupHtml.$this->insightPopover().$this->insightScript().'</div>',
        );
    }

    /**
     * @param  list<string>|null  $columns
     * @return list<string>
     */
    private function normalizeColumns(?array $columns): array
    {
        $available = array_keys($this->columnLabels());
        $columns = collect($columns ?? $available)
            ->filter(fn (mixed $column): bool => is_string($column) && in_array($column, $available, true))
            ->unique()
            ->values()
            ->all();

        return $columns !== [] ? $columns : $available;
    }

    /**
     * @return array<string, string>
     */
    private function columnLabels(): array
    {
        return [
            'pc' => 'Nome PC',
            'score' => 'Punteggio',
            'updates' => 'Aggiornamenti',
            'network' => 'Velocita rete',
            'hours' => 'Ore acceso e sbloccato',
        ];
    }

    /**
     * @param  list<string>  $columns
     */
    private function tableHeaders(array $columns): string
    {
        $labels = $this->columnLabels();
        $width = number_format(100 / max(1, count($columns)), 4, '.', '');

        return collect($columns)
            ->map(fn (string $column): string => '<th style="width:'.$width.'%">'.e($labels[$column] ?? $column).'</th>')
            ->implode('');
    }

    /**
     * Un PC va nei "dati parziali" solo se il motivo riguarda una colonna
     * che il report sta effettivamente mostrando (richiesto esplicitamente,
     * 22/09/2026) - "unavailable" (nessuna telemetria affatto per questo
     * PC) resta sempre rilevante, qualunque colonna sia stata scelta,
     * perché non è un problema su un singolo dato ma sull'intero PC.
     *
     * @param  array<string, mixed>  $pc
     * @param  list<string>  $columns
     */
    private function isPartialForColumns(array $pc, array $columns): bool
    {
        $status = (string) data_get($pc, 'data_quality.status', 'complete');

        if ($status === 'unavailable') {
            return true;
        }

        if ($status !== 'partial') {
            return false;
        }

        return $this->relevantReasons($pc, $columns)->isNotEmpty();
    }

    /**
     * @param  array<string, mixed>  $pc
     * @param  list<string>  $columns
     * @return Collection<int, string>
     */
    private function relevantReasons(array $pc, array $columns): Collection
    {
        if ((string) data_get($pc, 'data_quality.status', 'complete') === 'unavailable') {
            return collect(data_get($pc, 'data_quality.reasons', []));
        }

        $reasons = collect(data_get($pc, 'data_quality.reasons', []));
        $reasonColumns = collect(data_get($pc, 'data_quality.reason_columns', []));

        return $reasons
            ->filter(fn (string $reason, int $index): bool => collect($reasonColumns->get($index, []))->intersect($columns)->isNotEmpty())
            ->values();
    }

    /**
     * Corpo dell'email, DIVERSO dal report completo (richiesto
     * esplicitamente, 18/09/2026: "nell'email mettiamo un html
     * diverso... la tabella PC per PC" resta solo nello ZIP allegato e
     * nell'anteprima nel gestionale) - un riepilogo esecutivo breve:
     * punteggio di sintesi 0-100, lo stesso riquadro "PC monitorati/
     * Normale/Buono/Critico/N/D" già presente nel report, un paragrafo
     * di sintesi generato dai dati reali, e un disclaimer in fondo.
     */
    public function emailSummaryHtml(MonitoringReport $report): HtmlString
    {
        $pcs = collect(data_get($report->content, 'pcs', []));
        $columns = $this->normalizeColumns(data_get($report->content, 'columns'));
        ['total' => $total, 'normal' => $normal, 'good' => $good, 'critical' => $critical, 'unknown' => $unknown] = $this->pcStatusCounts($pcs);
        $score = $this->healthScore($pcs, $total, $columns);
        [$scoreBg, $scoreText, $scoreLabel] = $this->healthScoreBand($score);
        $synthesis = $this->healthSynthesis($total, $normal, $good, $critical, $unknown, $score);
        $logoHtml = '<img src="cid:'.MonitoringReportMail::INLINE_LOGO_FILENAME.'" width="92" alt="Zeniith" style="display:block;width:92px;max-width:92px;height:auto;border:0;outline:none;text-decoration:none;">';

        // Stile SOLO inline, mai un blocco <style> (bug reale, 18/09/2026:
        // "0 colori e solo scritto, veramente brutto") - la maggior parte
        // dei client email (Outlook desktop in testa) elimina il <style>
        // in testa al documento, lasciando solo testo grezzo senza
        // nessuna delle regole CSS. Layout a tabelle innestate (tecnica
        // standard per l'HTML email "a prova di client"), niente grid/
        // flexbox/box-shadow/variabili CSS: nessuno di questi è affidabile
        // in un client email.
        $summaryCard = fn (string $bg, string $text, string $value, string $label): string => '<td width="20%" valign="top" style="padding:0 3px;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="background:'.$bg.';border-radius:10px;padding:14px 4px;">'
            .'<div style="font-family:Arial,Helvetica,sans-serif;font-size:22px;line-height:1;font-weight:700;color:'.$text.';">'.e($value).'</div>'
            .'<div style="font-family:Arial,Helvetica,sans-serif;font-size:9px;line-height:1.3;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:'.$text.';margin-top:6px;">'.e($label).'</div>'
            .'</td></tr></table></td>';

        return new HtmlString(
            '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef2f7;padding:32px 12px;">'
            .'<tr><td align="center">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;">'

            // Intestazione con il nome del prodotto (richiesto
            // esplicitamente, 18/09/2026: "rendiamoli più accattivanti
            // come una cosa seria tipo Business Insight").
            .'<tr><td style="background:#0f6fa7;padding:26px 32px;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
            .'<td valign="middle" width="102">'
            .$logoHtml
            .'</td>'
            .'<td valign="middle" style="padding-left:12px;">'
            .'<div style="font-size:10.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:#bfe0f5;">'.e(MonitoringReportMail::PRODUCT_NAME).'</div>'
            .'<div style="font-size:17px;font-weight:700;color:#ffffff;margin-top:2px;">'.e($report->customer->name).' · '.e($report->period_start->format('m/Y')).'</div>'
            .'</td>'
            .'</tr></table>'
            .'</td></tr>'

            // Card del punteggio.
            .'<tr><td style="padding:30px 32px 6px;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="background:'.$scoreBg.';border-radius:14px;padding:26px 20px;">'
            .'<div style="font-size:42px;line-height:1;font-weight:800;color:'.$scoreText.';">'.e((string) $score).'<span style="font-size:19px;font-weight:700;">/100</span></div>'
            .'<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:12px auto 0;"><tr><td style="background:#ffffff;border-radius:999px;padding:5px 14px;font-size:10.5px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:'.$scoreText.';">'.e($scoreLabel).'</td></tr></table>'
            .'<div style="max-width:420px;margin:14px auto 0;font-size:11.5px;line-height:1.5;font-style:italic;color:#4a6082;">Media pesata di salute dei PC monitorati, copertura dei dati e qualità di rete registrata nel periodo.</div>'
            .'</td></tr></table>'
            .'</td></tr>'

            // Riepilogo PC (stesso riquadro del report completo).
            .'<tr><td style="padding:22px 32px 6px;">'
            .'<div style="font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#8a93ab;margin-bottom:10px;">Riepilogo PC</div>'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
            .$summaryCard('#eaf1fb', '#00509d', (string) $total, 'PC monitorati')
            .$summaryCard('#e7f6ed', '#0e5c36', (string) $normal, 'Senza evidenze critiche')
            .$summaryCard('#fff3d6', '#946000', (string) $good, 'Da monitorare')
            .$summaryCard('#fde3e0', '#a01818', (string) $critical, 'Da verificare')
            .$summaryCard('#ecf0f6', '#33466b', (string) $unknown, 'Dati insufficienti')
            .'</tr></table>'
            .'<div style="font-size:10px;line-height:1.5;color:#6b7890;margin-top:10px;">Le valutazioni sono basate sui dati disponibili e sui campioni raccolti dal monitoraggio, non su una rilevazione continua di tutte le 24 ore.</div>'
            .'</td></tr>'

            // Sintesi.
            .'<tr><td style="padding:22px 32px 4px;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="background:#f5f8fc;border-left:3px solid #0f6fa7;border-radius:6px;padding:16px 18px;font-size:13px;line-height:1.6;color:#173b67;">'.e($synthesis).'</td></tr></table>'
            .'</td></tr>'

            // Nota per aprire il dettaglio tecnico completo.
            .'<tr><td style="padding:18px 32px 0;">'
            .'<div style="font-size:12px;line-height:1.6;color:#4a6082;">Il dettaglio tecnico completo, PC per PC, è nel file allegato a questa email.</div>'
            .'</td></tr>'

            // Disclaimer (richiesto esplicitamente, 18/09/2026: piccolo,
            // grigio quasi sul bianco).
            .'<tr><td style="padding:28px 32px 30px;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #eef1f6;padding-top:16px;font-size:9px;line-height:1.6;color:#e3e7ed;">Il punteggio e la sintesi qui sopra sono generati automaticamente dai dati raccolti durante il monitoraggio periodico e hanno scopo puramente informativo: non costituiscono una diagnosi tecnica né sostituiscono una verifica diretta da parte del team Zeniith.</td></tr></table>'
            .'</td></tr>'

            .'</table>'
            .'</td></tr>'
            .'</table>',
        );
    }

    /**
     * @return array{total: int, normal: int, good: int, critical: int, unknown: int}
     */
    private function pcStatusCounts(Collection $pcs): array
    {
        return [
            'total' => $pcs->count(),
            'normal' => $pcs->filter(fn (array $pc): bool => (int) ($pc['score'] ?? 0) >= 5)->count(),
            'good' => $pcs->filter(fn (array $pc): bool => (int) ($pc['score'] ?? 0) >= 3 && (int) ($pc['score'] ?? 0) < 5)->count(),
            'critical' => $pcs->filter(fn (array $pc): bool => (int) ($pc['score'] ?? 0) > 0 && (int) ($pc['score'] ?? 0) < 3)->count(),
            'unknown' => $pcs->filter(fn (array $pc): bool => ! isset($pc['score']))->count(),
        ];
    }

    /**
     * Punteggio 0-100 dell'andamento generale (richiesto esplicitamente,
     * 18/09/2026: "fai un calcolo per capire che voto dare in generale
     * all'andamento di quello che controlliamo") - media pesata di 3
     * componenti, ciascuno già 0-100:
     * - salute PC (70%): media dei punteggi 1-5 di ogni PC, normalizzata;
     * - copertura (20%): quota di PC con un punteggio reale, non N/D;
     * - rete (10%): quota di PC senza problemi di rete (verde/WiFi=100,
     *   giallo=50, rosso=0).
     *
     * @param  Collection<int, array<string, mixed>>  $pcs
     * @param  list<string>  $columns
     */
    private function healthScore(Collection $pcs, int $total, array $columns): int
    {
        if ($total === 0) {
            return 0;
        }

        $scored = $pcs->filter(fn (array $pc): bool => isset($pc['score']));
        $pcHealth = $scored->isEmpty() ? 0.0 : $scored->avg(fn (array $pc): float => ((int) $pc['score']) / 5 * 100);
        $coverage = ($scored->count() / $total) * 100;

        // Nessuna penalità di rete se la relativa colonna non e' stata
        // scelta per questo report - punteggio neutro (100) invece di 0
        // peso, cosi' il resto della formula resta proporzionato agli
        // stessi pesi relativi.
        $network = 100.0;
        if (in_array('network', $columns, true)) {
            $networked = $pcs->filter(fn (array $pc): bool => in_array(data_get($pc, 'network.status'), ['green', 'yellow', 'red', 'blue'], true));
            $network = $networked->isEmpty() ? 100.0 : $networked->avg(fn (array $pc): float => match (data_get($pc, 'network.status')) {
                'green', 'blue' => 100.0,
                'yellow' => 50.0,
                'red' => 0.0,
                default => 100.0,
            });
        }

        $score = (0.7 * $pcHealth) + (0.2 * $coverage) + (0.1 * $network);

        return (int) max(0, min(100, round($score)));
    }

    /**
     * @return array{0: string, 1: string, 2: string} colore sfondo, colore testo, etichetta
     */
    private function healthScoreBand(int $score): array
    {
        return match (true) {
            $score >= 80 => ['#e7f6ed', '#0e5c36', 'Punteggio salute digitale - senza evidenze critiche'],
            $score >= 50 => ['#fff3d6', '#946000', 'Punteggio salute digitale - Da monitorare'],
            default => ['#fde3e0', '#a01818', 'Punteggio salute digitale - da verificare'],
        };
    }

    private function healthSynthesis(int $total, int $normal, int $good, int $critical, int $unknown, int $score): string
    {
        if ($total === 0) {
            return 'Non sono disponibili PC monitorati in questo periodo: non è disponibile una valutazione.';
        }

        $synthesis = "Su {$total} PC monitorati, {$normal} non mostrano evidenze critiche nei dati raccolti e {$good} sono da monitorare.";

        if ($critical > 0) {
            $synthesis .= " {$critical} ".($critical === 1 ? 'PC richiede' : 'PC richiedono').' una verifica prioritaria.';
        }

        if ($unknown > 0) {
            $synthesis .= " {$unknown} ".($unknown === 1 ? 'PC non ha' : 'PC non hanno').' fornito dati sufficienti per una valutazione completa.';
        }

        // Mai un'affermazione assoluta ("nessuna criticità", punto) -
        // richiesto esplicitamente, 18/09/2026: "non dobbiamo mai dare
        // la conferma al 100%" - il dato riguarda solo ciò che il
        // monitoraggio ha effettivamente rilevato nel periodo, non una
        // garanzia sullo stato reale dei PC.
        $synthesis .= $score < 50
            ? ' Si segnalano criticità da verificare: consultare il dettaglio tecnico allegato.'
            : ($critical > 0
                ? ' Nei dati raccolti non emergono criticità diffuse, ma si consiglia di verificare i PC segnalati.'
                : ' Nei dati raccolti non emergono evidenze di criticità rilevanti nel periodo.');

        return $synthesis;
    }

    private function slicePercent(int $value, int $total): string
    {
        if ($total === 0) {
            return '0';
        }

        return number_format(($value / $total) * 100, 2, '.', '');
    }

    private function chartPercent(int $value, int $total): string
    {
        if ($total === 0) {
            return '0%';
        }

        return number_format(($value / $total) * 100, 0, ',', '').'%';
    }

    /**
     * Posiziona l'etichetta sul punto medio REALE della fetta (angolo a
     * meta' strada tra inizio e fine, stessa logica del conic-gradient:
     * 0% = ore 12, senso orario), non su coordinate fisse - altrimenti
     * finisce fuori dalla propria fetta ogni volta che la distribuzione
     * reale dei dati e' diversa da quella per cui le coordinate erano
     * state tarate a occhio.
     *
     * @param  float  $startPercent  inizio della fetta sulla torta (0-100)
     * @param  float  $endPercent  fine della fetta sulla torta (0-100)
     */
    private function chartLabel(string $status, int $count, string $percent, float $startPercent, float $endPercent): string
    {
        if ($count === 0) {
            return '';
        }

        $midPercent = ($startPercent + $endPercent) / 2;
        $angle = deg2rad(($midPercent / 100) * 360);
        // Frazione del raggio a cui piazzare il centro dell'etichetta -
        // abbastanza vicino al bordo da restare dentro l'anello colorato,
        // abbastanza lontano dal centro da non sovrapporsi ad altre
        // etichette quando le fette sono strette.
        $radius = 34.0;

        $left = 50 + $radius * sin($angle);
        $top = 50 - $radius * cos($angle);

        return '<span class="pie-label pie-label-'.e($status).'" style="left:'.number_format($left, 2, '.', '').'%;top:'.number_format($top, 2, '.', '').'%">'.e($percent).'</span>';
    }

    /**
     * Riga della tabella, usata sia per i PC completi sia per quelli con
     * dati parziali/mancanti - stesse colonne per entrambi (richiesto
     * esplicitamente, 18/09/2026), ogni cella mostra il proprio dato reale
     * quando disponibile, "Dato non disponibile"/simile quando no. Un PC
     * incompleto aggiunge solo una nota sotto il nome col motivo.
     *
     * @param  array<string, mixed>  $pc
     * @param  list<string>  $popups
     */
    private function pcRow(array $pc, string $idPrefix, array &$popups, array $columns): string
    {
        $name = (string) ($pc['technical_hostname'] ?? 'PC sconosciuto');
        $user = filled($pc['habitual_user'] ?? null)
            ? '<br><small>Utente: '.e((string) $pc['habitual_user']).'</small>'
            : '';
        $qualityStatus = (string) data_get($pc, 'data_quality.status', 'complete');
        $qualityNote = '';
        if ($this->isPartialForColumns($pc, $columns)) {
            $qualityLabel = (string) data_get($pc, 'data_quality.label', $qualityStatus === 'unavailable' ? 'Dati non disponibili' : 'Dati parziali');
            $reasons = $this->relevantReasons($pc, $columns)->implode(' ');
            $qualityNote = '<br><small class="cell-warning" style="background:transparent;padding:0">'.e($qualityLabel).($reasons !== '' ? ' - '.e($reasons) : '').'</small>';
        }

        $score = isset($pc['score']) ? (int) $pc['score'] : null;
        $scoreId = $idPrefix.'-score';
        $networkId = $idPrefix.'-network';
        $hoursId = $idPrefix.'-hours';
        $updatesId = $idPrefix.'-updates';
        $scoreClass = match (true) {
            $score === null => 'cell-muted',
            $score >= 5 => 'cell-ok',
            $score >= 3 => 'cell-warning',
            default => 'cell-critical',
        };
        $updatesStatus = (string) ($pc['updates']['status'] ?? 'unknown');
        // Etichette leggibili (corretto 17/09/2026, bug reale: qui veniva
        // stampata la parola di stato grezza "orange" invece del testo,
        // unico posto rimasto perché questa anteprima è un HTML costruito
        // a mano, separato dalla tabella amministrativa - vedi
        // show.blade.php per l'altra metà dello stesso fix).
        $updatesLabel = match ($updatesStatus) {
            'green' => 'Aggiornato',
            'orange' => 'Facoltativi',
            'red' => 'Da aggiornare',
            default => 'Dati non disponibili al momento della scansione',
        };
        $updatesClass = match ($updatesStatus) {
            'green' => 'cell-ok',
            'orange' => 'cell-warning',
            'red' => 'cell-critical',
            default => 'cell-muted',
        };
        $hours = $this->hoursLabel($pc);
        $networkStatus = (string) ($pc['network']['status'] ?? 'unknown');
        $networkClass = match ($networkStatus) {
            'green' => 'cell-ok',
            'yellow' => 'cell-warning',
            'blue' => 'cell-info',
            'red' => 'cell-critical',
            default => 'cell-muted',
        };
        // WiFi (richiesto esplicitamente, 17/09/2026): mai i Mbps grezzi
        // quando la scheda è wireless - stessa scritta "WiFi" già usata
        // nella tabella amministrativa.
        $networkLabel = $networkStatus === 'blue'
            ? 'WiFi'
            : (string) data_get($pc, 'network.negotiated_speed', 'Dato non disponibile');
        if (in_array('score', $columns, true)) {
            $popups[] = $this->scorePopup($scoreId, $pc);
        }
        if (in_array('network', $columns, true)) {
            $popups[] = $this->networkPopup($networkId, $pc);
        }
        if (in_array('hours', $columns, true)) {
            $popups[] = $this->hoursPopup($hoursId, $pc, $name);
        }
        if (in_array('updates', $columns, true)) {
            $popups[] = $this->updatesPopup($updatesId, $pc);
        }

        // Attributi per filtri/ordinamento lato client (richiesto
        // esplicitamente, 18/09/2026: pillole cliccabili e colonne
        // ordinabili a 3 stati crescente/decrescente/normale) - stesso
        // bucket già usato per il colore del punteggio, non una
        // classificazione parallela che potrebbe disallinearsi.
        $qualityBucket = match (true) {
            $score === null => 'unavailable',
            $score >= 5 => 'ok',
            $score >= 3 => 'warning',
            default => 'critical',
        };
        $hasNote = $qualityStatus !== 'complete' ? '1' : '0';
        $underOneGbps = in_array($networkStatus, ['yellow', 'red'], true) ? '1' : '0';
        $scoreSortValue = $score ?? -1;
        $networkSortValue = $this->networkMbpsForSort($pc, $networkStatus);
        $hoursRaw = $pc['active_unlocked_hours'] ?? null;
        $hoursSortValue = is_numeric($hoursRaw) ? (float) $hoursRaw : -1;

        $cells = [
            'pc' => '<td><strong>'.e($name).'</strong>'.$user.$qualityNote.'</td>',
            'score' => '<td class="score-cell '.$scoreClass.'" data-sort-value="'.e((string) $scoreSortValue).'">'.$this->scorePopupLink($scoreId, $score).'</td>',
            'updates' => '<td class="click-cell '.$updatesClass.'">'.$this->popupLink($updatesId, $updatesLabel, 'cell-button').'</td>',
            'network' => '<td class="click-cell '.$networkClass.'" data-sort-value="'.e((string) $networkSortValue).'">'.$this->popupLink($networkId, $networkLabel, 'cell-button').'</td>',
            'hours' => '<td class="click-cell cell-ok" data-sort-value="'.e((string) $hoursSortValue).'">'.$this->popupLink($hoursId, $hours, 'cell-button').'</td>',
        ];

        return '<tr data-quality="'.e($qualityBucket).'" data-has-note="'.$hasNote.'" data-network-under-1gbps="'.$underOneGbps.'">'
            .collect($columns)->map(fn (string $column): string => $cells[$column] ?? '')->implode('')
            .'</tr>';
    }

    /**
     * Mbps numerici per l'ordinamento della colonna "Velocita rete" -
     * WiFi e "dato non disponibile" non sono paragonabili a un numero
     * reale, restano in fondo (-1) invece di essere stimati.
     *
     * @param  array<string, mixed>  $pc
     */
    private function networkMbpsForSort(array $pc, string $networkStatus): float
    {
        if ($networkStatus === 'blue') {
            return -1;
        }

        $raw = data_get($pc, 'network.negotiated_speed');
        if (! is_string($raw) || ! preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*(Mbps|Gbps)/i', $raw, $matches)) {
            return -1;
        }

        $value = (float) str_replace(',', '.', $matches[1]);

        return strtolower($matches[2]) === 'gbps' ? $value * 1000 : $value;
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function hoursLabel(array $pc): string
    {
        $hours = $pc['active_unlocked_hours'] ?? null;
        $daily = collect(data_get($pc, 'active_unlocked_hours_daily', []));

        if (! is_numeric($hours)) {
            if ($daily->isNotEmpty()) {
                return 'Dato parziale / non consolidato';
            }

            return 'Dato non disponibile';
        }

        // Bug reale corretto il 18/09/2026: la media veniva letta da
        // raw.activity.daily_average - il vecchio dato del trigger Zabbix,
        // calcolato su un periodo diverso da quello che le ore realmente
        // usano dopo i fix di oggi (partenza dal primo evento arrivato,
        // non sempre dal primo del mese). Ora si calcola dalla stessa
        // lista di giorni realmente mostrata nel popup sotto, non da una
        // fonte parallela che può disallinearsi.
        if ((float) $hours === 0.0 && $daily->isEmpty()) {
            return '0,0 h rilevate (giorno corrente non consolidato)';
        }

        if ($daily->isNotEmpty()) {
            $dailyHours = $daily
                ->pluck('hours')
                ->filter(fn (mixed $hours): bool => is_numeric($hours));

            if ($dailyHours->isEmpty()) {
                return 'Dato parziale / non consolidato';
            }

            $average = $dailyHours->avg();

            return number_format((float) $hours, 1, ',', '').' h (media '.number_format($average, 1, ',', '').' h/g)';
        }

        return number_format((float) $hours, 1, ',', '').' h';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function popupLink(string $id, string $label, string $class = ''): string
    {
        $classes = trim('v2-cell-detail-btn '.$class);

        return '<button type="button" class="'.e($classes).'" data-zn-popup-id="'.e($id).'">'.e($label).'</button>';
    }

    private function scorePopupLink(string $id, ?int $score): string
    {
        $scoreText = $score === null ? '-' : (string) $score;
        $stars = $score !== null && $score > 0
            ? str_repeat('★', min(5, $score))
            : '';

        return '<button type="button" class="v2-cell-detail-btn score-button" data-zn-popup-id="'.e($id).'">'
            .'<span class="score-value">'.e($scoreText).'</span>'
            .($stars !== '' ? '<span class="score-stars" aria-hidden="true">'.e($stars).'</span>' : '')
            .'</button>';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function scorePopup(string $id, array $pc): string
    {
        $score = isset($pc['score']) ? (int) $pc['score'] : null;
        $status = match (true) {
            $score === null => ['Dato non disponibile', 'cell-muted'],
            $score >= 5 => ['Senza evidenze critiche', 'cell-ok'],
            $score >= 3 => ['Da monitorare', 'cell-warning'],
            default => ['Da verificare', 'cell-critical'],
        };

        $disk = $this->diskFreeMetric($pc);
        $ram = $this->metricPercent($pc, 'ram_used_percent');
        $cpu = $this->metricPercent($pc, 'cpu_used_percent');

        return '<div id="'.e($id).'" class="zn-template" data-zn-title="Punteggio PC" data-zn-status="'.e($status[0]).'" data-zn-severity="'.e($this->severityFromClass($status[1])).'">'
            .'<p>Il punteggio nasce dai parametri tecnici disponibili nel monitoraggio: stato rete, ore rilevate, CPU, RAM e disco.</p>'
            .'<table class="mini-table"><thead><tr><th>Parametro</th><th>Valore</th><th>Esito</th></tr></thead><tbody>'
            .$this->metricRow('CPU media', $cpu, $this->higherIsWorseClass($cpu))
            .$this->metricRow('RAM media', $ram, $this->higherIsWorseClass($ram))
            .$this->metricRow('Disco libero', $disk, $this->lowerIsWorseClass($disk))
            .'</tbody></table>'
            .'<p><strong>Azione:</strong> se il valore scende sotto il normale, verificare i parametri evidenziati e la nota della velocita rete.</p>'
            .'</div>';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function hoursPopup(string $id, array $pc, string $name): string
    {
        // Dettaglio giorno per giorno (richiesto esplicitamente,
        // 17/09/2026: "mi deve uscire per giorni e quante ore ha fatto
        // quel giorno") - una riga per ogni giorno reale del periodo, non
        // più una singola stima "giorni ~ media".
        $daily = collect(data_get($pc, 'active_unlocked_hours_daily', []));
        // Primo/ultimo accesso della giornata (richiesto esplicitamente,
        // 18/09/2026: "accesso il 1 della giornata e l'ultimo della
        // giornata") - orari reali (login/sblocco più presto, blocco/
        // logout più tardi), non stimati.
        $rows = $daily->isEmpty()
            ? '<tr><td colspan="5">Dato non disponibile</td></tr>'
            : $daily->map(fn (array $day): string => '<tr><td>'.e(Carbon::parse($day['date'])->format('d/m/Y')).'</td>'
                .'<td>'.e($day['first_access'] ?? '-').'</td>'
                .'<td>'.e($day['last_access'] ?? '-').'</td>'
                .'<td class="'.(is_numeric($day['hours'] ?? null) ? 'cell-ok' : 'cell-muted').'">'.e(is_numeric($day['hours'] ?? null) ? number_format((float) $day['hours'], 1, ',', '').' h' : 'Dato parziale / non consolidato').'</td>'
                .'<td class="cell-muted">'.e(is_numeric($day['standby_hours'] ?? null) ? number_format((float) $day['standby_hours'], 1, ',', '').' h' : '-').'</td></tr>')->implode('');

        return '<div id="'.e($id).'" class="zn-template" data-zn-title="Ore accensione · '.e($name).'" data-zn-status="Senza evidenze critiche" data-zn-severity="ok">'
            .'<p>Indica le ore di utilizzo ricostruite dai dati disponibili per ciascun giorno del periodo analizzato; il valore dipende dai campioni e dagli eventi ricevuti dal monitoraggio. La colonna standby è calcolata solo nella finestra Accesso-Ultimo.</p>'
            .'<table class="mini-table"><thead><tr><th>Giorno</th><th>Accesso</th><th>Ultimo</th><th>Ore</th><th>Ore standby</th></tr></thead><tbody>'
            .$rows
            .'</tbody></table>'
            .'<p><strong>Azione:</strong> un giorno con un valore molto alto o molto basso rispetto agli altri puo meritare una verifica.</p>'
            .'</div>';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function networkPopup(string $id, array $pc): string
    {
        $status = (string) data_get($pc, 'network.status', 'unknown');
        $speed = e((string) data_get($pc, 'network.negotiated_speed', 'Dato non disponibile'));
        $adapterMaxSpeed = data_get($pc, 'network.adapter_max_speed');
        $detail = data_get($pc, 'network.detail');

        if (! filled($detail)) {
            $detail = 'Nei dati della scansione più recente non emergono evidenze di anomalia di rete; la valutazione resta limitata ai campioni ricevuti.';
        }

        // Severità reale dello stato (richiesto esplicitamente,
        // 18/09/2026: "in azione spiega sempre la stessa cosa e non va
        // per niente bene") - prima solo "yellow" diventava un avviso,
        // "red" risultava "ok" (pallino verde su un PC sotto i 100 Mbps).
        $severity = match ($status) {
            'red' => 'critical',
            'yellow' => 'warning',
            'blue' => 'info',
            'green' => 'ok',
            default => 'info',
        };

        // Azione che varia davvero con lo stato, non più un unico testo
        // fisso mostrato anche quando non c'è nulla da verificare.
        $action = match ($status) {
            'red' => 'Verificare urgentemente cavo, porta e switch: la velocità rilevata è molto sotto lo standard.',
            'yellow' => 'Se la scheda supporta velocità superiori, verificare cavo, porta o switch.',
            'blue' => 'Collegamento WiFi: non confrontabile con le soglie di un cavo; valutare solo se sono presenti segnalazioni operative.',
            'green' => 'In base ai dati della scansione più recente non emergono interventi specifici da pianificare.',
            default => 'Dato non ancora disponibile per questo PC.',
        };

        // Capacità massima della scheda (richiesto esplicitamente,
        // 18/09/2026: "qui non dice a quanto può andare la scheda di
        // rete") - assente dal popup finora, solo usata internamente per
        // decidere il colore/dettaglio.
        $adapterMaxRow = filled($adapterMaxSpeed)
            ? '<p><strong>Velocità massima scheda:</strong> '.e((string) $adapterMaxSpeed).'</p>'
            : '';

        return '<div id="'.e($id).'" class="zn-template" data-zn-title="Velocita rete" data-zn-status="'.e($speed).'" data-zn-severity="'.e($severity).'">'
            .$adapterMaxRow
            .'<p>'.e((string) $detail).'</p>'
            .'<p><strong>Azione:</strong> '.e($action).'</p>'
            .'</div>';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function updatesPopup(string $id, array $pc): string
    {
        $status = (string) ($pc['updates']['status'] ?? 'unknown');
        $label = match ($status) {
            'green' => 'Aggiornato',
            'orange' => 'Facoltativi',
            'red' => 'Da aggiornare',
            default => 'Dati non disponibili al momento della scansione',
        };
        $severity = match ($status) {
            'green' => 'ok',
            'orange' => 'warning',
            'red' => 'critical',
            default => 'info',
        };
        $items = collect(data_get($pc, 'updates.items', []));
        $detail = $items->isEmpty()
            ? '<p>Nella scansione più recente non sono emersi aggiornamenti Windows in sospeso.</p>'
            : '<table class="mini-table"><thead><tr><th>Aggiornamento</th><th>Gravità</th></tr></thead><tbody>'.$items->map(function (array $update): string {
                $severityLabel = filled($update['severity'] ?? null) ? (string) $update['severity'] : 'Facoltativo';
                $class = in_array(strtolower($severityLabel), ['critical', 'important'], true) ? 'cell-critical' : 'cell-warning';

                return '<tr><td>'.e((string) ($update['title'] ?? 'Aggiornamento senza titolo')).'</td>'
                    .'<td class="'.$class.'">'.e($severityLabel).'</td></tr>';
            })->implode('').'</tbody></table>';

        // Azione che varia con lo stato reale, non più un unico testo
        // fisso mostrato anche su un PC già aggiornato (richiesto
        // esplicitamente, 18/09/2026: "in azione spiega sempre la stessa
        // cosa e non va per niente bene").
        $action = match ($status) {
            'green' => 'In base alla scansione più recente non emergono aggiornamenti in sospeso da pianificare.',
            'orange' => 'Solo facoltativi: possono attendere, ma è consigliato installarli quando possibile.',
            'red' => 'Installare al più presto gli aggiornamenti critici/importanti; i facoltativi possono attendere.',
            default => 'Dato non ancora disponibile per questo PC.',
        };

        return '<div id="'.e($id).'" class="zn-template" data-zn-title="Aggiornamenti Windows" data-zn-status="'.e($label).'" data-zn-severity="'.e($severity).'">'
            .$detail
            .'<p><strong>Azione:</strong> '.e($action).'</p>'
            .'</div>';
    }

    private function insightPopover(): string
    {
        return '<aside class="v2-insight-popover" data-zn-popover hidden role="dialog" aria-live="polite">'
            .'<button type="button" class="v2-insight-close" data-zn-popover-close aria-label="Chiudi">×</button>'
            .'<h3 data-zn-popover-title></h3>'
            .'<span class="v2-insight-status" data-zn-popover-status></span>'
            .'<div data-zn-popover-body></div>'
            .'</aside>';
    }

    private function insightScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var report = document.currentScript.closest('.zn-report');
    if (!report) return;
    var popover = report.querySelector('[data-zn-popover]');
    if (!popover) return;
    var title = popover.querySelector('[data-zn-popover-title]');
    var status = popover.querySelector('[data-zn-popover-status]');
    var body = popover.querySelector('[data-zn-popover-body]');
    var close = popover.querySelector('[data-zn-popover-close]');

    var closeTimer = null;

    function closePopover() {
        popover.classList.remove('is-open');
        window.clearTimeout(closeTimer);
        closeTimer = window.setTimeout(function () {
            popover.hidden = true;
        }, 160);
    }

    function openPopover(button) {
        var template = report.querySelector('#' + button.getAttribute('data-zn-popup-id'));
        if (!template) return;

        window.clearTimeout(closeTimer);
        title.textContent = template.getAttribute('data-zn-title') || 'Dettaglio';
        status.textContent = template.getAttribute('data-zn-status') || 'Informativo';
        status.className = 'v2-insight-status v2-insight-status-' + (template.getAttribute('data-zn-severity') || 'info');
        body.innerHTML = template.innerHTML;
        popover.hidden = false;
        popover.classList.remove('is-open');

        var rect = button.getBoundingClientRect();
        var margin = 12;
        var width = popover.offsetWidth || 420;
        var height = popover.offsetHeight || 260;
        var left = Math.max(margin, Math.min(rect.left, window.innerWidth - width - margin));
        var below = rect.bottom + 10;
        var above = rect.top - height - 10;
        var top = below + height + margin <= window.innerHeight ? below : Math.max(margin, above);

        if (top + height + margin > window.innerHeight) {
            top = Math.max(margin, window.innerHeight - height - margin);
        }

        popover.style.left = left + 'px';
        popover.style.top = top + 'px';

        // Forza un reflow prima di aggiungere la classe, altrimenti il
        // browser accorpa "hidden=false" e "is-open" nello stesso frame e
        // la transizione non parte mai (nessun cambiamento visibile da
        // animare).
        void popover.offsetWidth;
        popover.classList.add('is-open');
    }

    report.addEventListener('click', function (event) {
        var button = event.target.closest('[data-zn-popup-id]');
        if (button) {
            event.preventDefault();
            openPopover(button);
            return;
        }

        if (!event.target.closest('[data-zn-popover]')) {
            closePopover();
        }
    });

    close.addEventListener('click', closePopover);

    var printButton = report.querySelector('[data-zn-print]');
    if (printButton) {
        printButton.addEventListener('click', function () {
            closePopover();
            window.print();
        });
    }

    // Chiude anche scorrendo la pagina (richiesto esplicitamente,
    // 18/09/2026: "non per forza dobbiamo cliccare x... se scrolliamo
    // esso si chiude") - non solo lo scroll della pagina intera ma anche
    // quello di un contenitore interno (es. tabella con overflow), per
    // questo 'scroll' va ascoltato in fase di cattura (non bubble di
    // default). Lo scroll DENTRO il popover stesso (una lista lunga di
    // aggiornamenti) non deve chiuderlo - sarebbe impossibile leggerla.
    document.addEventListener('scroll', function (event) {
        if (popover.hidden) return;
        if (event.target === popover || (event.target.nodeType === 1 && popover.contains(event.target))) return;
        closePopover();
    }, true);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closePopover();
    });

    // Filtri e ricerca (richiesto esplicitamente, 18/09/2026: le pillole
    // "Tutti/Da verificare/..." erano solo decorative) - operano sulla
    // tabella principale "Salute PC", dove sta la barra dei filtri.
    var searchInput = report.querySelector('.filters input[type="text"]');
    var pills = report.querySelectorAll('.filters .pill');
    var mainTable = report.querySelector('.health-table');
    var mainRows = mainTable ? Array.prototype.slice.call(mainTable.querySelectorAll('tbody > tr')) : [];
    var pillFilters = {
        'Tutti': 'all',
        'Da verificare': 'critical',
        'Da monitorare': 'warning',
        'Senza evidenze critiche': 'ok',
        'Dati non disponibili': 'unavailable',
        'Con note attive': 'notes',
        'Rete sotto 1 Gbps': 'slow-network'
    };
    var activeFilter = 'all';

    function applyFilters() {
        var term = searchInput ? searchInput.value.trim().toLowerCase() : '';
        mainRows.forEach(function (row) {
            var matchesFilter = true;
            if (activeFilter === 'notes') {
                matchesFilter = row.getAttribute('data-has-note') === '1';
            } else if (activeFilter === 'slow-network') {
                matchesFilter = row.getAttribute('data-network-under-1gbps') === '1';
            } else if (activeFilter !== 'all') {
                matchesFilter = row.getAttribute('data-quality') === activeFilter;
            }
            var matchesTerm = term === '' || row.textContent.toLowerCase().indexOf(term) !== -1;
            row.style.display = (matchesFilter && matchesTerm) ? '' : 'none';
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    pills.forEach(function (pill) {
        pill.addEventListener('click', function () {
            for (var i = 0; i < pills.length; i++) {
                pills[i].classList.remove('active');
            }
            pill.classList.add('active');
            activeFilter = pillFilters[pill.textContent.trim()] || 'all';
            applyFilters();
        });
    });

    // Ordinamento colonne a 3 stati: crescente, decrescente, normale
    // (richiesto esplicitamente, 18/09/2026) - Punteggio, Velocita rete e
    // Ore acceso e sbloccato, indipendente per ciascuna delle due tabelle
    // (Salute PC e PC con dati parziali), che condividono le stesse
    // colonne da oggi.
    var sortableColumns = { 1: true, 3: true, 4: true };

    function makeSortable(table) {
        var tbody = table.querySelector('tbody');
        if (!tbody) return;
        var originalOrder = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
        var headers = table.querySelectorAll('thead th');
        var sortedColumn = null;
        var sortedDirection = null;

        headers.forEach(function (th, index) {
            if (!sortableColumns[index]) return;
            th.style.cursor = 'pointer';
            th.title = 'Clicca per ordinare';

            th.addEventListener('click', function () {
                var next;
                if (sortedColumn !== index) {
                    next = 'asc';
                } else if (sortedDirection === 'asc') {
                    next = 'desc';
                } else {
                    next = null;
                }

                if (next === null) {
                    sortedColumn = null;
                    sortedDirection = null;
                    originalOrder.forEach(function (row) { tbody.appendChild(row); });
                    return;
                }

                sortedColumn = index;
                sortedDirection = next;

                var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
                rows.sort(function (a, b) {
                    var cellA = a.children[index];
                    var cellB = b.children[index];
                    var valueA = parseFloat(cellA ? cellA.getAttribute('data-sort-value') : '') || -1;
                    var valueB = parseFloat(cellB ? cellB.getAttribute('data-sort-value') : '') || -1;

                    return next === 'asc' ? valueA - valueB : valueB - valueA;
                });
                rows.forEach(function (row) { tbody.appendChild(row); });
            });
        });
    }

    var sortableTables = report.querySelectorAll('.health-table');
    for (var t = 0; t < sortableTables.length; t++) {
        makeSortable(sortableTables[t]);
    }
}());
</script>
HTML;
    }

    private function severityFromClass(string $class): string
    {
        return match ($class) {
            'cell-ok' => 'ok',
            'cell-warning' => 'warning',
            'cell-critical' => 'critical',
            default => 'info',
        };
    }

    /**
     * @param  array{period: array{from: string, to: string}, pcs: list<array<string, mixed>>, totals: array<string, int>}  $snapshot
     */
    private function collectedDataPeriodLabel(array $snapshot): string
    {
        $dates = collect($snapshot['pcs'])
            ->flatMap(fn (array $pc): array => collect(data_get($pc, 'active_unlocked_hours_daily', []))
                ->pluck('date')
                ->filter(fn (mixed $date): bool => is_string($date) && $date !== '')
                ->all())
            ->map(fn (string $date): ?Carbon => $this->parseReportDate($date))
            ->filter()
            ->sortBy(fn (Carbon $date): int => $date->timestamp)
            ->values();

        if ($dates->isEmpty()) {
            return Carbon::parse((string) data_get($snapshot, 'period.from'))->format('d/m/Y')
                .' - '.Carbon::parse((string) data_get($snapshot, 'period.to'))->format('d/m/Y');
        }

        return $dates->first()->format('d/m/Y').' - '.$dates->last()->format('d/m/Y');
    }

    private function parseReportDate(string $date): ?Carbon
    {
        try {
            return Carbon::parse($date)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function metricPercent(array $pc, string $metric): string
    {
        $value = data_get($pc, 'raw.metrics.'.$metric);

        if (! is_numeric($value)) {
            return 'Dato non disponibile';
        }

        return number_format((float) $value, 1, ',', '').'%';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function diskFreeMetric(array $pc): string
    {
        $percent = data_get($pc, 'raw.metrics.disk_free_percent');
        $freeGb = data_get($pc, 'raw.metrics.disk_free_gb');
        $totalGb = data_get($pc, 'raw.metrics.disk_total_gb');

        if (! is_numeric($percent)) {
            return is_numeric($freeGb)
                ? number_format((float) $freeGb, 1, ',', '').' GB liberi'
                : 'Dato non disponibile';
        }

        if ((float) $percent <= 0.0 && is_numeric($freeGb) && (float) $freeGb > 0.0) {
            if (is_numeric($totalGb) && (float) $totalGb > 0.0) {
                $percent = ((float) $freeGb / (float) $totalGb) * 100;
            } else {
                return number_format((float) $freeGb, 1, ',', '').' GB liberi';
            }
        }

        $value = number_format((float) $percent, 1, ',', '').'%';

        if (is_numeric($freeGb)) {
            $value .= ' ('.number_format((float) $freeGb, 1, ',', '').' GB liberi)';
        }

        return $value;
    }

    private function metricRow(string $label, string $value, string $class): string
    {
        $result = match ($class) {
            'cell-critical' => 'Da verificare',
            'cell-warning' => 'Da monitorare',
            'cell-ok' => 'Senza evidenze critiche',
            default => 'N/D',
        };

        return '<tr><td>'.e($label).'</td><td class="'.$class.'">'.e($value).'</td><td class="'.$class.'">'.e($result).'</td></tr>';
    }

    private function higherIsWorseClass(string $value): string
    {
        $number = $this->percentNumber($value);

        return match (true) {
            $number === null => 'cell-muted',
            $number >= 90 => 'cell-critical',
            $number >= 80 => 'cell-warning',
            default => 'cell-ok',
        };
    }

    private function lowerIsWorseClass(string $value): string
    {
        $number = $this->percentNumber($value);

        return match (true) {
            $number === null => 'cell-muted',
            $number < 10 => 'cell-critical',
            $number < 20 => 'cell-warning',
            default => 'cell-ok',
        };
    }

    private function percentNumber(string $value): ?float
    {
        if (! preg_match('/([0-9]+(?:[,.][0-9]+)?)/', $value, $matches)) {
            return null;
        }

        return (float) str_replace(',', '.', $matches[1]);
    }
}
