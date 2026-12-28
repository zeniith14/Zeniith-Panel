<?php

namespace Tests\Feature;

use App\Models\ContractSection;
use App\Models\CustomerSite;
use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Services\Documents\PlaceholderRenderer;
use App\Services\Documents\QuoteContextBuilder;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\QuoteGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * I placeholder "calcolati" (calc_formula), l'equivalente dei ruoli
 * Costo/Canone/Sconto/Totale del vecchio sistema.
 */
class DocumentCalculatedFieldsTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-calc-fields-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_a_calculated_placeholder_is_derived_from_manual_values(): void
    {
        Storage::fake('local');

        DocumentPlaceholder::query()->updateOrCreate(['key' => 'quote.discount_percent'], [
            'category' => 'quote', 'label' => 'Sconto %', 'source' => 'quote.discount_percent', 'is_manual' => true,
        ]);
        DocumentPlaceholder::query()->updateOrCreate(['key' => 'quote.monthly_price_net'], [
            'category' => 'quote', 'label' => 'Canone netto', 'source' => 'quote.monthly_price_net',
            'calc_formula' => 'offer.monthly_price * (1 - quote.discount_percent / 100)',
        ]);
        DocumentPlaceholder::query()->updateOrCreate(['key' => 'offer.name'], [
            'category' => 'offer', 'label' => 'Offerta', 'source' => 'offer.name', 'is_manual' => true, 'is_required' => true,
        ]);
        DocumentPlaceholder::query()->updateOrCreate(['key' => 'offer.monthly_price'], [
            'category' => 'offer', 'label' => 'Canone', 'source' => 'offer.monthly_price', 'is_manual' => true,
        ]);
        DocumentPlaceholder::query()->updateOrCreate(['key' => 'customer.name'], ['category' => 'customer', 'label' => 'Cliente', 'source' => 'customer.name']);
        DocumentPlaceholder::query()->updateOrCreate(['key' => 'site.name'], ['category' => 'site', 'label' => 'Sede', 'source' => 'site.name']);
        DocumentPlaceholder::query()->updateOrCreate(['key' => 'document.number'], ['category' => 'document', 'label' => 'Numero', 'source' => 'document.number']);

        $template = DocumentTemplate::factory()->create([
            'body' => '<p>{{customer.name}} {{site.name}} {{document.number}} {{offer.name}} Canone netto: {{quote.monthly_price_net}}</p>',
        ]);
        $site = CustomerSite::factory()->create();

        $request = new QuoteGenerationRequest($template, $site, User::factory()->create(), [
            'offer.name' => 'Fibra 1G',
            'offer.monthly_price' => '100',
            'quote.discount_percent' => '10',
        ]);

        // Il calcolo (100 * (1 - 10/100) = 90) verificato direttamente sul contesto, prima del rendering.
        $context = app(QuoteContextBuilder::class)->build($request);
        $context = app(PlaceholderRenderer::class)->applyCalculations($context);
        $this->assertSame('90,00', data_get($context, 'quote.monthly_price_net'));

        $version = app(QuoteGeneratorService::class)->generate($request);

        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));
    }

    public function test_a_composite_contract_renders_the_main_body_and_its_sections_together(): void
    {
        Storage::fake('local');

        $section = ContractSection::factory()->create([
            'title' => 'Condizioni generali', 'slug' => 'condizioni-generali',
            'body' => '<h2>Condizioni generali</h2><p>Valide per {{customer.name}}</p>',
        ]);
        $template = DocumentTemplate::factory()->create([
            'body' => '<h1>Preventivo {{document.number}}</h1><p>{{customer.name}} - {{site.name}} - {{offer.name}}</p>',
        ]);
        $template->sections()->attach($section->id, ['sort_order' => 0]);

        $site = CustomerSite::factory()->create();
        $version = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            $template, $site, User::factory()->create(), ['offer.name' => 'Fibra 1G'],
        ));

        $this->assertSame($section->id, $template->fresh()->sections->first()->id);
        $this->assertStringContainsString('Condizioni generali', $template->fresh()->fullBody());
        $pdf = Storage::disk('local')->get($version->path);
        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
