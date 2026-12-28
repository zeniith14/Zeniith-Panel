<?php

namespace Tests\Feature;

use App\Enums\DocumentVersionStatus;
use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Documents\ContractGeneratorService;
use App\Services\Documents\MissingPlaceholderDataException;
use App\Services\Documents\PlaceholderContextBuilder;
use App\Support\CustomerDriveDisk;
use App\Support\Documents\ContractGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class ContractGeneratorServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Stesso pattern di MonitoringReportArchiverTest: il disco delle
        // Cartelle è costruito con Storage::build() su un root assoluto da
        // config, Storage::fake('local') non lo intercetta.
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-contract-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    private function assignment(): SiteAssignment
    {
        $site = CustomerSite::factory()->create();
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id, 'connection_type' => 'pppoe', 'pppoe_username' => 'user.acme', 'pppoe_password' => 'S3cret!pwd']);
        $assignment = SiteAssignment::factory()->create([
            'customer_site_id' => $site->id,
            'service_plan_id' => ServicePlan::factory()->create(['name' => 'Fibra 1G'])->id,
            'ip_assignment_id' => $ip->id,
        ]);

        return $assignment;
    }

    public function test_it_stores_a_pdf_and_records_version_metadata(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create();
        $assignment = $this->assignment();
        $template = DocumentTemplate::factory()->create();
        $workOrder = WorkOrder::factory()->create(['customer_site_id' => $assignment->customer_site_id]);

        $version = app(ContractGeneratorService::class)->generate(new ContractGenerationRequest($template, $assignment, $operator, $workOrder));

        Storage::disk('local')->assertExists($version->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));
        $this->assertSame(1, $version->version_number);
        $this->assertSame(DocumentVersionStatus::Active, $version->status);
        $this->assertSame($operator->id, $version->generated_by_id);
        $this->assertSame($workOrder->id, $version->work_order_id);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($version->path)), $version->checksum);
        $this->assertSame($template->id, $version->parameters['template_id']);
    }

    public function test_it_also_archives_the_document_in_the_customer_folders(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create();
        $assignment = $this->assignment();
        $customer = $assignment->site->customer;

        $version = app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(DocumentTemplate::factory()->create(), $assignment, $operator));

        $folderItem = $version->folderItem;
        $this->assertNotNull($folderItem);
        $this->assertSame('file', $folderItem->type);
        $this->assertStringEndsWith('-v1.pdf', $folderItem->name);
        $this->assertSame((string) now()->year, $folderItem->parent->name);
        $this->assertSame('Contratti', $folderItem->parent->parent->name);
        $this->assertTrue($folderItem->parent->parent->parent->is_root);

        $stored = app(CustomerDriveDisk::class)->forCustomer($customer)->get($folderItem->disk_filename);
        $this->assertStringStartsWith('%PDF', $stored);
    }

    public function test_regeneration_keeps_history_and_supersedes_previous_version(): void
    {
        Storage::fake('local');
        $service = app(ContractGeneratorService::class);
        $request = new ContractGenerationRequest(DocumentTemplate::factory()->create(), $this->assignment(), User::factory()->create());

        $first = $service->generate($request);
        $second = $service->generate($request);

        $this->assertSame($first->document_id, $second->document_id);
        $this->assertSame(2, $second->version_number);
        $this->assertSame(DocumentVersionStatus::Superseded, $first->fresh()->status);
        Storage::disk('local')->assertExists($first->path);
        Storage::disk('local')->assertExists($second->path);
        // Ogni versione resta come file separato nelle Cartelle, non sovrascritto.
        $this->assertNotSame($first->folderItem->id, $second->folderItem->id);
    }

    public function test_voiding_keeps_file_and_history(): void
    {
        Storage::fake('local');
        $service = app(ContractGeneratorService::class);
        $operator = User::factory()->create();
        $version = $service->generate(new ContractGenerationRequest(DocumentTemplate::factory()->create(), $this->assignment(), $operator));

        $service->void($version, $operator, 'Errore dati');

        $version->refresh();
        $this->assertSame(DocumentVersionStatus::Voided, $version->status);
        $this->assertSame('Errore dati', $version->void_reason);
        Storage::disk('local')->assertExists($version->path);
        $this->expectException(InvalidArgumentException::class);
        $service->void($version, $operator, 'Doppio');
    }

    public function test_missing_required_data_creates_nothing(): void
    {
        Storage::fake('local');
        $assignment = $this->assignment();
        $assignment->update(['service_plan_id' => null, 'label' => '']);

        try {
            app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(DocumentTemplate::factory()->create(), $assignment, User::factory()->create()));
            $this->fail('Expected exception');
        } catch (MissingPlaceholderDataException $e) {
            $this->assertContains('offer.name', $e->missing);
        }

        $this->assertDatabaseCount('document_versions', 0);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_work_order_from_another_site_is_rejected(): void
    {
        Storage::fake('local');
        $this->expectException(InvalidArgumentException::class);

        app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(
            DocumentTemplate::factory()->create(), $this->assignment(), User::factory()->create(), WorkOrder::factory()->create(),
        ));
    }

    public function test_pppoe_password_is_never_available_to_templates(): void
    {
        $context = app(PlaceholderContextBuilder::class)->build($this->assignment());

        $this->assertSame('user.acme', $context['network']['pppoe_username']);
        $this->assertStringNotContainsString('S3cret!pwd', json_encode($context));
    }
}
