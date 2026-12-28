<?php

namespace App\Mail;

use App\Models\MonitoringReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use ZipArchive;

class MonitoringReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly MonitoringReport $report, public readonly string $summaryHtml) {}

    // Nome del prodotto (richiesto esplicitamente, 18/09/2026: "rendiamoli
    // più accattivanti come una cosa seria tipo Business Insight") - lo
    // stesso nome compare nell'oggetto dell'email, nell'intestazione del
    // riepilogo e nel nome del file allegato, per coerenza.
    public const PRODUCT_NAME = 'Zeniith Digital Insight';

    public const INLINE_LOGO_FILENAME = 'zeniith-logo.png';

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: self::PRODUCT_NAME.' · '.$this->report->customer->name.' · '.$this->report->period_start->format('m/Y'),
        );
    }

    // Corpo dell'email = solo il riepilogo esecutivo (richiesto
    // esplicitamente, 18/09/2026: "nell'email mettiamo un html diverso") -
    // il report completo PC per PC resta nello ZIP allegato, non nel
    // corpo del messaggio.
    public function content(): Content
    {
        return new Content(htmlString: $this->summaryHtml);
    }

    /**
     * Oltre al corpo HTML, l'allegato ZIP (richiesto esplicitamente,
     * 18/09/2026: "voglio mandare l'allegato html con zip") - stesso
     * principio già usato dal vecchio Business Insight Report (rimosso):
     * molti client email bloccano gli allegati .html direttamente, lo
     * ZIP è solo un contenitore per evitare quel blocco. Aprendo l'HTML
     * dallo ZIP nel proprio browser, il cliente ha anche i pulsanti/
     * popup interattivi che nel corpo dell'email non funzionano (i
     * client email disattivano il JavaScript).
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $html = (string) $this->report->html;
        $baseName = 'Zeniith-Digital-Insight-'.$this->report->period_start->format('Y-m');

        return [
            Attachment::fromData(fn (): string => $this->buildZip($html, $baseName.'.html'), $baseName.'.zip')
                ->withMime('application/zip'),
            Attachment::fromPath(public_path('images/'.self::INLINE_LOGO_FILENAME))
                ->as(self::INLINE_LOGO_FILENAME)
                ->withMime('image/png'),
        ];
    }

    private function buildZip(string $html, string $htmlFilename): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'monitoring-report-zip-');

        $zip = new ZipArchive;
        $zip->open($tempPath, ZipArchive::OVERWRITE);
        $zip->addFromString($htmlFilename, $html);
        $zip->close();

        $contents = file_get_contents($tempPath);
        unlink($tempPath);

        return $contents;
    }
}
