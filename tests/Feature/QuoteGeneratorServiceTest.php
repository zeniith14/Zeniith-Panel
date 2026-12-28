<?php

namespace Tests\Feature;

use App\Enums\DocumentVersionStatus;
use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Services\Documents\MissingPlaceholderDataException;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\DefaultDocumentPlaceholders;
use App\Support\Documents\QuoteGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuoteGeneratorServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-quote-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);

        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::markExistingAsManual();
        DefaultDocumentPlaceholders::ensureDefaultQuoteTemplate();
        DefaultDocumentPlaceholders::ensureDefaultVoipQuoteTemplate();
        DefaultDocumentPlaceholders::ensureDefaultVideoSurveillanceQuoteTemplate();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    private function internetTemplate(): DocumentTemplate
    {
        return DocumentTemplate::query()->where('slug', 'preventivo-connettivita')->firstOrFail();
    }

    public function test_it_generates_a_quote_pdf_from_manual_values_and_archives_it_in_the_customer_folders(): void
    {
        Storage::fake('local');
        $site = CustomerSite::factory()->create();
        $customer = $site->customer;
        $operator = User::factory()->create();

        $version = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            $this->internetTemplate(), $site, $operator, [
                'offer.name' => 'Fibra 1G',
                'offer.service_type' => 'FTTH',
                'offer.bandwidth_down_mbps' => '1000',
                'offer.bandwidth_up_mbps' => '300',
                'offer.monthly_price' => '49,90',
                'quote.setup_price' => '150',
                'quote.valid_until' => '31/12/2026',
                'quote.notes' => 'Attivazione entro 15gg',
            ],
        ));

        $this->assertSame(1, $version->version_number);
        $this->assertSame(DocumentVersionStatus::Active, $version->status);
        Storage::disk('local')->assertExists($version->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));
        $this->assertSame('quote', $version->document->type);
        $this->assertSame($customer->id, $version->document->customer_id);
        $this->assertSame('Fibra 1G', $version->parameters['manual_values']['offer.name']);

        $folderItem = $version->folderItem;
        $this->assertNotNull($folderItem);
        $this->assertSame((string) now()->year, $folderItem->parent->name);
        $this->assertSame('Preventivi', $folderItem->parent->parent->name);
        $this->assertTrue($folderItem->parent->parent->parent->is_root);
    }

    public function test_it_generates_a_quote_for_a_different_subcategory_with_its_own_fields(): void
    {
        Storage::fake('local');
        $site = CustomerSite::factory()->create();
        $template = DocumentTemplate::query()->where('slug', 'preventivo-videosorveglianza')->firstOrFail();

        $version = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            $template, $site, User::factory()->create(), [
                'offer.name' => 'Kit videosorveglianza 8 canali',
                'offer.monthly_price' => '29,90',
                'quote.camera_count' => '8',
                'quote.nvr_channels' => '8',
                'quote.storage_days' => '30',
            ],
        ));

        $pdf = Storage::disk('local')->get($version->path);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_missing_required_manual_data_is_rejected(): void
    {
        $site = CustomerSite::factory()->create();

        $this->expectException(MissingPlaceholderDataException::class);

        app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest($this->internetTemplate(), $site, User::factory()->create(), []));
    }

    public function test_each_generation_creates_a_new_document_instead_of_a_new_version(): void
    {
        Storage::fake('local');
        $site = CustomerSite::factory()->create();
        $operator = User::factory()->create();
        $request = new QuoteGenerationRequest($this->internetTemplate(), $site, $operator, ['offer.name' => 'Fibra 1G']);

        $first = app(QuoteGeneratorService::class)->generate($request);
        $second = app(QuoteGeneratorService::class)->generate($request);

        $this->assertNotSame($first->document_id, $second->document_id);
        $this->assertSame(1, $second->version_number);
    }

    public function test_an_inactive_template_is_rejected(): void
    {
        $site = CustomerSite::factory()->create();
        $template = DocumentTemplate::factory()->create(['is_active' => false]);

        $this->expectException(\InvalidArgumentException::class);

        app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest($template, $site, User::factory()->create()));
    }
}
