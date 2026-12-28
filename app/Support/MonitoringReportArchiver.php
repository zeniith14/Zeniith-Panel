<?php

namespace App\Support;

use App\Models\CustomerFolderItem;
use App\Models\MonitoringReport;

/**
 * Stesso principio già stabilito per il vecchio Business Insight Report
 * (rimosso, vedi commit 9404123): un report inviato al cliente non è un
 * semplice PDF/HTML che passa e sparisce, ma un documento del fascicolo
 * digitale - va archiviato nelle Cartelle del cliente, che restano il
 * repository documentale UNICO (nessuna copia duplicata altrove).
 *
 * Richiesto esplicitamente (18/09/2026: "il report deve stare anche
 * qui... dove si salvano ma devono essere salvati nella cartella del
 * cliente"), riferendosi alla cartella "Cartelle" già usata per
 * l'archivio del vecchio sistema (es. BusinessInsight-2026-09.html).
 */
class MonitoringReportArchiver
{
    public function __construct(
        private readonly CustomerFolderManager $folders,
        private readonly CustomerDriveDisk $drive,
    ) {}

    /**
     * Archivia il documento HTML del report nella cartella
     * Report/PC/{anno} del cliente. Se per lo stesso mese esiste già un
     * file archiviato (es. un reinvio dopo una correzione), lo SOSTITUISCE
     * invece di crearne una copia - stessa regola già in vigore per il
     * vecchio archivio: "Non voglio copie duplicate".
     */
    public function archive(MonitoringReport $report, string $html): CustomerFolderItem
    {
        $customer = $report->customer;
        $parent = $this->folders->resolvePath($customer, ['Report', 'PC', (string) $report->period_start->year]);
        $filename = $this->documentName($report);
        $stored = $this->drive->putContents($customer, $html, 'html', 'text/html');

        return $this->folders->putFile($customer, $parent, $filename, $stored, null);
    }

    public function documentName(MonitoringReport $report): string
    {
        return 'Zeniith-Digital-Insight-'.$report->period_start->format('Y-m').'.html';
    }

    /**
     * Trova (senza creare nulla) il documento già archiviato per questo
     * report - null se non è ancora stato archiviato (es. mai inviato con
     * successo). Usata dalla pagina del report per collegarsi direttamente
     * al documento ufficiale nelle Cartelle del cliente.
     */
    public function findArchivedItem(MonitoringReport $report): ?CustomerFolderItem
    {
        $customer = $report->customer;
        $parent = $this->folders->findPath($customer, ['Report', 'PC', (string) $report->period_start->year]);
        if ($parent === null) {
            return null;
        }

        $normalizedName = $this->folders->normalizedName($this->documentName($report));

        return CustomerFolderItem::query()
            ->where('parent_id', $parent->id)
            ->where('type', 'file')
            ->where('active_name', $normalizedName)
            ->first();
    }
}
