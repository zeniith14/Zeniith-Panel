<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerFolderItem;
use App\Models\MonitoringReport;
use App\Support\CustomerDriveDisk;
use App\Support\CustomerFolderManager;
use App\Support\MonitoringReportArchiver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Richiesto esplicitamente (18/09/2026: "il report deve stare anche
 * qui... devono essere salvati nella cartella del cliente") - stesso
 * principio già stabilito per il vecchio Business Insight Report
 * (rimosso): un report inviato va archiviato nelle Cartelle del cliente,
 * repository documentale unico (Report/PC/{anno}).
 */
class MonitoringReportArchiverTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Stesso pattern di CustomerFolderControllerTest: il disco delle
        // Cartelle è costruito con Storage::build() su un root assoluto da
        // config, Storage::fake('local') non lo intercetta.
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-monitoring-report-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    private function archiver(): MonitoringReportArchiver
    {
        return app(MonitoringReportArchiver::class);
    }

    private function report(Customer $customer, string $periodStart = '2026-09-01'): MonitoringReport
    {
        return MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => $periodStart,
            'period_end' => Carbon::parse($periodStart)->endOfMonth(),
            'status' => 'draft',
        ]);
    }

    public function test_archive_creates_the_report_pc_year_folder_structure(): void
    {
        $customer = Customer::factory()->create();
        $report = $this->report($customer);

        $item = $this->archiver()->archive($report, '<h1>Report</h1>');

        $this->assertSame('Zeniith-Digital-Insight-2026-09.html', $item->name);
        $this->assertSame('2026', $item->parent->name);
        $this->assertSame('PC', $item->parent->parent->name);
        $this->assertSame('Report', $item->parent->parent->parent->name);
        $this->assertTrue($item->parent->parent->parent->parent->is_root);
    }

    public function test_archiving_the_same_month_again_replaces_the_file_instead_of_duplicating_it(): void
    {
        $customer = Customer::factory()->create();
        $report = $this->report($customer);

        $first = $this->archiver()->archive($report, '<h1>Prima versione</h1>');
        $firstDiskFilename = $first->disk_filename;

        $second = $this->archiver()->archive($report, '<h1>Versione rinviata</h1>');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, CustomerFolderItem::query()->where('parent_id', $first->parent_id)->count());
        $this->assertNotSame($firstDiskFilename, $second->fresh()->disk_filename);

        $contents = app(CustomerDriveDisk::class)->forCustomer($customer)->get($second->fresh()->disk_filename);
        $this->assertStringContainsString('Versione rinviata', $contents);
        // Il vecchio file fisico va rimosso, non lasciato orfano sul disco.
        $this->assertFalse(app(CustomerDriveDisk::class)->forCustomer($customer)->exists($firstDiskFilename));
    }

    public function test_find_archived_item_returns_the_stored_document(): void
    {
        $customer = Customer::factory()->create();
        $report = $this->report($customer);
        $archived = $this->archiver()->archive($report, '<h1>Documento ufficiale</h1>');

        $found = $this->archiver()->findArchivedItem($report);

        $this->assertNotNull($found);
        $this->assertSame($archived->id, $found->id);
    }

    public function test_find_archived_item_returns_null_when_the_report_is_not_archived(): void
    {
        $customer = Customer::factory()->create();
        $report = $this->report($customer);

        $this->assertNull($this->archiver()->findArchivedItem($report));
    }

    /**
     * Stesso bug già corretto per il vecchio archivio: il vincolo unico
     * (parent_id, active_name) su customer_folder_items non distingue file
     * da cartelle - se il cliente ha già un FILE chiamato esattamente
     * "Report" nella root, l'archiviazione deve fallire con un messaggio
     * comprensibile, non un QueryException grezzo.
     */
    public function test_archiving_fails_clearly_when_a_file_already_occupies_the_folder_name(): void
    {
        $customer = Customer::factory()->create();
        $report = $this->report($customer);
        $manager = app(CustomerFolderManager::class);
        $root = $manager->rootFor($customer);
        $manager->createFile($customer, $root, 'Report', ['disk_filename' => (string) Str::uuid(), 'mime_type' => 'text/plain', 'size_bytes' => 1, 'extension' => 'txt'], null);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('esiste già un file con questo nome');

        $this->archiver()->archive($report, '<h1>Report</h1>');
    }
}
