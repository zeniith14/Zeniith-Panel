<?php

namespace App\Http\Controllers;

use App\Actions\UpdateZabbixMonitoringReport;
use App\Http\Requests\GenerateMonitoringReportRequest;
use App\Mail\MonitoringReportMail;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Support\MonitoringReportArchiver;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class MonitoringReportsController extends Controller
{
    /**
     * Bug reale (18/09/2026, "500 Server Error"): il limite di memoria di
     * default di PHP-FPM (128MB) basta a mandare in "Allowed memory size
     * exhausted" un cliente con storico pesante (De Prova S.R.L., molti
     * PC, dettaglio giorno per giorno per ciascuno) anche solo per
     * elencare o leggere i report già salvati, figurarsi rigenerarli.
     * Stesso identico problema (e stessa soluzione, ampio margine non un
     * numero indovinato) già documentato in docker/nginx.conf per il
     * vecchio controller "regenerate()" - qui va rifatto perché quel
     * controller non esiste più.
     *
     * Bug reale (22/09/2026): 512M qui non bastava comunque per un mese
     * pesante (De Prova, settembre) - il memory_limit di base di PHP-FPM è
     * stato alzato a 1G in docker/php.ini. Questo ini_set() deve restare
     * allineato a quel valore (mai più basso), altrimenti abbasserebbe di
     * nuovo il limite proprio per le richieste che generano il report.
     */
    public function __construct()
    {
        ini_set('memory_limit', '1G');
        set_time_limit(600);
    }

    public function index(Customer $customer): View
    {
        // L'elenco mostra solo periodo/stato/totali (vedi
        // monitoring-reports/index.blade.php) - mai html o source_data,
        // che per un cliente con storico pesante possono da soli pesare
        // diversi MB PER RIGA e sono la causa principale dell'esaurimento
        // di memoria qui, non il resto della query.
        $reports = MonitoringReport::query()
            ->where('customer_id', $customer->id)
            ->select(['id', 'customer_id', 'period_start', 'period_end', 'status', 'content', 'prepared_at'])
            ->latest('period_start')
            ->paginate(12);

        return view('monitoring-reports.index', [
            'customer' => $customer,
            'reports' => $reports,
            'defaultMonth' => now()->toDisplayTimezone()->subMonthNoOverflow()->format('Y-m'),
        ]);
    }

    public function store(
        GenerateMonitoringReportRequest $request,
        Customer $customer,
        UpdateZabbixMonitoringReport $updateReport,
    ): RedirectResponse {
        $validated = $request->validated();
        $month = Carbon::createFromFormat('Y-m', (string) $validated['month'])->startOfMonth();

        try {
            $report = $updateReport->execute(
                $customer,
                $month->clone(),
                $month->clone()->endOfMonth(),
                $request->user(),
                (array) $validated['columns'],
            );
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('monitoring-reports.index', $customer)
                ->with('status', $e->getMessage());
        }

        return redirect()
            ->route('monitoring-reports.show', [$customer, $report])
            ->with('status', 'Report Zabbix rigenerato.');
    }

    public function show(Customer $customer, MonitoringReport $monitoringReport, MonitoringReportArchiver $archiver): View
    {
        abort_unless($monitoringReport->customer_id === $customer->id, 404);

        return view('monitoring-reports.show', [
            'customer' => $customer,
            'report' => $monitoringReport,
            'archivedItem' => $archiver->findArchivedItem($monitoringReport),
        ]);
    }

    public function preview(Customer $customer, MonitoringReport $monitoringReport): View
    {
        abort_unless($monitoringReport->customer_id === $customer->id, 404);

        return view('monitoring-reports.preview', [
            'customer' => $customer,
            'report' => $monitoringReport,
        ]);
    }

    public function approve(Customer $customer, MonitoringReport $monitoringReport, Request $request): RedirectResponse
    {
        abort_unless($monitoringReport->customer_id === $customer->id, 404);

        if ($monitoringReport->approved_at === null) {
            $monitoringReport->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
        }

        return redirect()
            ->route('monitoring-reports.show', [$customer, $monitoringReport])
            ->with('status', 'Report approvato.');
    }

    public function send(Customer $customer, MonitoringReport $monitoringReport, Request $request, MonitoringReportArchiver $archiver, UpdateZabbixMonitoringReport $updateReport): RedirectResponse
    {
        abort_unless($monitoringReport->customer_id === $customer->id, 404);

        if ($monitoringReport->sent_at !== null) {
            return redirect()
                ->route('monitoring-reports.show', [$customer, $monitoringReport])
                ->with('status', 'Report già inviato.');
        }

        if ($monitoringReport->approved_at === null) {
            return redirect()
                ->route('monitoring-reports.show', [$customer, $monitoringReport])
                ->with('status', 'Approva il report prima di inviarlo.');
        }

        // La scelta di CHI riceve questo invio specifico si fa qui, non
        // nella scheda cliente (richiesto esplicitamente, 18/09/2026: "se
        // c'è email alternativa... deve inviarlo qui", poi corretto:
        // "non deve essere sempre inclusa devo selezionare io dove deve
        // andare") - NESSUN indirizzo, nemmeno quello principale, è
        // incluso di default: solo quelli spuntati in questo invio, e
        // solo se fanno parte del magazzino di questo cliente (mai un
        // indirizzo arbitrario non presente in quell'elenco).
        $recipients = array_values(array_intersect(
            (array) $request->input('emails', []),
            $customer->selectableReportRecipients(),
        ));

        if ($recipients === []) {
            return redirect()
                ->route('monitoring-reports.show', [$customer, $monitoringReport])
                ->with('status', 'Seleziona almeno un destinatario prima di inviare.');
        }

        try {
            // Il corpo dell'email usa il riassunto compatto
            // (emailSummaryHtml, tutto inline senza blocco <style>), non
            // l'html completo del report tecnico (richiesto esplicitamente,
            // 22/09/2026: si torna indietro sulla scelta del 21/09 - commit
            // 4bacd65 "Send full report html in monitoring emails" - perché
            // il report completo usa classi CSS in un <style> che la
            // maggior parte dei client email, Gmail incluso, elimina in
            // automatico, lasciando solo markup senza colori né punteggio).
            // L'html completo resta comunque nell'allegato zip (vedi
            // MonitoringReportMail::attachments()).
            $summaryHtml = (string) $updateReport->emailSummaryHtml($monitoringReport);
            Mail::to($recipients)->send(new MonitoringReportMail($monitoringReport, $summaryHtml));
        } catch (\Throwable $e) {
            $monitoringReport->update(['last_send_error' => $e->getMessage()]);

            return redirect()
                ->route('monitoring-reports.show', [$customer, $monitoringReport])
                ->with('status', 'Invio fallito: '.$e->getMessage());
        }

        $monitoringReport->update([
            'status' => 'sent',
            'sent_by' => $request->user()->id,
            'sent_at' => now(),
            'sent_to' => implode(', ', $recipients),
            'last_send_error' => null,
        ]);

        // Archiviazione nelle Cartelle del cliente separata dall'invio
        // (richiesto esplicitamente, 18/09/2026: "il report deve stare
        // anche qui... nella cartella del cliente") - un problema qui non
        // deve mai far risultare come "fallita" un'email già consegnata,
        // quindi l'errore va in un campo dedicato (archive_error), non in
        // last_send_error.
        try {
            $archiver->archive($monitoringReport, (string) $monitoringReport->html);
            $monitoringReport->update(['archive_error' => null]);
        } catch (\Throwable $e) {
            $monitoringReport->update(['archive_error' => $e->getMessage()]);
        }

        return redirect()
            ->route('monitoring-reports.show', [$customer, $monitoringReport])
            ->with('status', 'Report inviato a '.implode(', ', $recipients).'.');
    }
}
