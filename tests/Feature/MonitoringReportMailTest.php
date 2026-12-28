<?php

namespace Tests\Feature;

use App\Mail\MonitoringReportMail;
use App\Models\Customer;
use App\Models\MonitoringReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/**
 * Richiesto esplicitamente (18/09/2026: "voglio mandare l'allegato html
 * con zip") - oltre al corpo HTML dell'email, un allegato ZIP con lo
 * stesso documento autosufficiente, così il cliente può aprirlo nel
 * proprio browser (dove i pulsanti/popup interattivi funzionano
 * davvero, a differenza del corpo dell'email dove i client bloccano il
 * JavaScript) - stesso principio già usato dal vecchio Business Insight
 * Report (rimosso).
 */
class MonitoringReportMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_mail_attaches_a_zip_named_after_the_report_period(): void
    {
        $customer = Customer::factory()->create(['name' => 'De Prova S.R.L.']);
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'html' => '<div class="zn-report"><h2>Riepilogo PC</h2></div>',
        ]);

        $attachments = (new MonitoringReportMail($report, '<div>riepilogo</div>'))->attachments();
        $attachment = $attachments[0];

        $this->assertCount(2, $attachments);
        $this->assertSame('Zeniith-Digital-Insight-2026-09.zip', $attachment->as);
        $this->assertSame('application/zip', $attachment->mime);
    }

    public function test_the_zip_contains_a_single_html_file_matching_the_email_body(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'html' => '<div class="zn-report"><h2>Riepilogo PC</h2><p>PC-01</p></div>',
        ]);

        $attachments = (new MonitoringReportMail($report, '<div>riepilogo</div>'))->attachments();
        $this->assertCount(2, $attachments);

        $zipBytes = $attachments[0]->attachWith(fn () => null, fn (\Closure $data): string => $data());
        $zipPath = tempnam(sys_get_temp_dir(), 'test-monitoring-report-zip-');
        file_put_contents($zipPath, $zipBytes);

        $zip = new ZipArchive;
        $zip->open($zipPath);

        $this->assertSame(1, $zip->numFiles);
        $this->assertSame('Zeniith-Digital-Insight-2026-09.html', $zip->getNameIndex(0));
        $this->assertStringContainsString('Riepilogo PC', $zip->getFromIndex(0));
        $this->assertStringContainsString('PC-01', $zip->getFromIndex(0));

        $zip->close();
        unlink($zipPath);
    }

    public function test_the_mail_includes_the_zeniith_logo_as_an_inline_png(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_at' => now(),
            'html' => '<div class="zn-report"></div>',
        ]);

        $attachments = (new MonitoringReportMail($report, '<img src="cid:zeniith-logo.png" alt="Zeniith">'))->attachments();
        $logo = $attachments[1];

        $this->assertSame(MonitoringReportMail::INLINE_LOGO_FILENAME, $logo->as);
        $this->assertSame('image/png', $logo->mime);
        $this->assertSame(public_path('images/zeniith-logo.png'), $logo->attachWith(fn (string $path): string => $path, fn () => null));
    }
}
