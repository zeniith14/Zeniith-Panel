<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Services\Documents\ContractGeneratorService;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\ContractGenerationRequest;
use App\Support\Documents\QuoteGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Il collegamento preventivo -> contratto, come i vecchi "document_source_links":
 * un contratto generato a partire da un preventivo lo referenzia, cosi si
 * puo' sempre risalire a quale offerta ha dato origine al contratto.
 */
class DocumentSourceLinkTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-source-link-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_a_contract_can_be_linked_to_its_source_quote(): void
    {
        Storage::fake('local');

        $site = CustomerSite::factory()->create();
        $customer = $site->customer;
        $quoteVersion = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            DocumentTemplate::factory()->create(['body' => '<p>{{offer.name}} {{customer.name}} {{site.name}} {{document.number}}</p>']),
            $site, User::factory()->create(), ['offer.name' => 'Fibra 1G'],
        ));

        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id]);
        $assignment = SiteAssignment::factory()->create([
            'customer_site_id' => $site->id,
            'service_plan_id' => ServicePlan::factory()->create()->id,
            'ip_assignment_id' => $ip->id,
        ]);

        $contractVersion = app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(
            DocumentTemplate::factory()->create(), $assignment, User::factory()->create(), null, $quoteVersion->document,
        ));

        $this->assertSame($quoteVersion->document_id, $contractVersion->document->source_document_id);
        $this->assertTrue($quoteVersion->document->fresh()->generatedDocuments->contains('id', $contractVersion->document_id));
    }

    public function test_a_source_quote_from_another_customer_is_rejected(): void
    {
        Storage::fake('local');

        $otherQuoteSite = CustomerSite::factory()->create();
        $otherQuote = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            DocumentTemplate::factory()->create(['body' => '<p>{{offer.name}} {{customer.name}} {{site.name}} {{document.number}}</p>']),
            $otherQuoteSite, User::factory()->create(), ['offer.name' => 'Fibra 1G'],
        ));

        $site = CustomerSite::factory()->create();
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id]);
        $assignment = SiteAssignment::factory()->create([
            'customer_site_id' => $site->id,
            'service_plan_id' => ServicePlan::factory()->create()->id,
            'ip_assignment_id' => $ip->id,
        ]);

        $this->expectException(\InvalidArgumentException::class);

        app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(
            DocumentTemplate::factory()->create(), $assignment, User::factory()->create(), null, $otherQuote->document,
        ));
    }

    public function test_it_can_generate_a_purchase_order_using_the_quote_engine(): void
    {
        Storage::fake('local');

        $site = CustomerSite::factory()->create();
        $template = DocumentTemplate::factory()->create(['body' => '<p>{{offer.name}} {{customer.name}} {{site.name}} {{document.number}}</p>']);

        $version = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            $template, $site, User::factory()->create(), ['offer.name' => 'Router MikroTik x10'], 'purchase_order',
        ));

        $this->assertSame('purchase_order', $version->document->type);
        $this->assertStringStartsWith('ORD-', $version->parameters['document_number']);
    }

    public function test_an_invalid_document_type_is_rejected(): void
    {
        $site = CustomerSite::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            DocumentTemplate::factory()->create(), $site, User::factory()->create(), [], 'invoice',
        ));
    }
}
