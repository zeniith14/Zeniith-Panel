<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Support\Documents\DefaultDocumentPlaceholders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuoteControllerTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-quote-controller-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);

        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::markExistingAsManual();
        DefaultDocumentPlaceholders::ensureDefaultQuoteTemplate();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_it_is_forbidden_without_permission(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('quotes.index', $customer))->assertForbidden();
    }

    public function test_it_generates_a_quote_from_manual_form_values(): void
    {
        Storage::fake('local');
        $site = CustomerSite::factory()->create();
        $customer = $site->customer;
        $template = DocumentTemplate::query()->where('slug', 'preventivo-connettivita')->firstOrFail();
        $user = $this->userWith('documents.view', 'documents.create');

        $response = $this->actingAs($user)->post(route('quotes.store', $customer), [
            'customer_site_id' => $site->id,
            'document_template_id' => $template->id,
            'manual' => [
                'offer.name' => 'Fibra 1G',
                'offer.monthly_price' => '49,90',
            ],
        ]);

        $response->assertRedirect(route('quotes.index', $customer));
        $this->assertDatabaseHas('documents', ['customer_id' => $customer->id, 'type' => 'quote']);

        $this->actingAs($user)->get(route('quotes.index', $customer))->assertOk()->assertSee('Fibra 1G');
    }

    public function test_a_site_from_another_customer_is_rejected(): void
    {
        $customer = Customer::factory()->create();
        $otherSite = CustomerSite::factory()->create();
        $template = DocumentTemplate::query()->where('slug', 'preventivo-connettivita')->firstOrFail();
        $user = $this->userWith('documents.view', 'documents.create');

        $this->actingAs($user)->post(route('quotes.store', $customer), [
            'customer_site_id' => $otherSite->id,
            'document_template_id' => $template->id,
            'manual' => ['offer.name' => 'Fibra 1G'],
        ])->assertSessionHasErrors('customer_site_id');
        $this->assertDatabaseCount('documents', 0);
    }
}
