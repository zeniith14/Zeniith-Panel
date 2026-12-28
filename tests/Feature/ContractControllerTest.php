<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\DocumentVersion;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Services\Documents\ContractGeneratorService;
use App\Support\Documents\ContractGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContractControllerTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-contract-controller-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    private function assignment(): SiteAssignment
    {
        return SiteAssignment::factory()->create(['service_plan_id' => ServicePlan::factory()->create()->id]);
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function url(SiteAssignment $assignment): array
    {
        return [$assignment->site->customer, $assignment->site, $assignment];
    }

    public function test_every_route_is_forbidden_without_permissions(): void
    {
        Storage::fake('local');
        $assignment = $this->assignment();
        $template = DocumentTemplate::factory()->create();
        $version = app(ContractGeneratorService::class)->generate(new ContractGenerationRequest($template, $assignment, User::factory()->create()));
        $document = $version->document;
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('contracts.index', $this->url($assignment)))->assertForbidden();
        $this->actingAs($user)->post(route('contracts.store', $this->url($assignment)), ['document_template_id' => $template->id])->assertForbidden();
        $this->actingAs($user)->post(route('documents.regenerate', $document))->assertForbidden();
        $this->actingAs($user)->get(route('documents.versions.download', [$document, $version]))->assertForbidden();
        $this->actingAs($user)->post(route('documents.versions.void', [$document, $version]), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($user)->get(route('document-templates.index'))->assertForbidden();
    }

    public function test_permissions_are_granular(): void
    {
        Storage::fake('local');
        $assignment = $this->assignment();
        $template = DocumentTemplate::factory()->create();
        $viewer = $this->userWith('documents.view');

        $this->actingAs($viewer)->get(route('contracts.index', $this->url($assignment)))->assertOk();
        $this->actingAs($viewer)->post(route('contracts.store', $this->url($assignment)), ['document_template_id' => $template->id])->assertForbidden();
        $this->assertDatabaseCount('document_versions', 0);
    }

    public function test_creator_can_generate_download_and_void(): void
    {
        Storage::fake('local');
        $assignment = $this->assignment();
        $template = DocumentTemplate::factory()->create();
        $user = $this->userWith('documents.view', 'documents.create', 'documents.void');

        $this->actingAs($user)->post(route('contracts.store', $this->url($assignment)), ['document_template_id' => $template->id])
            ->assertRedirect(route('contracts.index', $this->url($assignment)));

        $version = DocumentVersion::query()->firstOrFail();
        $this->actingAs($user)->get(route('contracts.index', $this->url($assignment)))->assertOk();
        $this->actingAs($user)->get(route('documents.versions.download', [$version->document, $version]))->assertOk();
        $this->actingAs($user)->post(route('documents.regenerate', $version->document))->assertRedirect();
        $this->assertDatabaseCount('document_versions', 2);
        $this->actingAs($user)->post(route('documents.versions.void', [$version->document, $version]), ['reason' => 'Errore'])->assertRedirect();
        $this->assertSame('voided', $version->fresh()->status->value);
    }

    public function test_missing_data_is_surfaced_as_validation_error(): void
    {
        Storage::fake('local');
        $assignment = $this->assignment();
        $assignment->update(['service_plan_id' => null, 'label' => '']);
        $template = DocumentTemplate::factory()->create();

        $this->actingAs($this->userWith('documents.create'))->post(route('contracts.store', $this->url($assignment)), ['document_template_id' => $template->id])
            ->assertSessionHasErrors('contract');
    }

    public function test_template_with_unknown_placeholder_is_rejected(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('document-templates.store'), [
            'name' => 'X', 'slug' => 'x', 'contract_type' => 'connectivity', 'body' => '<p>{{customer.nope}}</p>',
        ])->assertSessionHasErrors('body');

        $this->actingAs($user)->post(route('document-templates.store'), [
            'name' => 'X', 'slug' => 'x', 'contract_type' => 'connectivity', 'body' => '<p>{{customer.name}}</p>',
        ])->assertRedirect(route('document-templates.index'));
        $this->assertDatabaseHas('document_templates', ['slug' => 'x']);
    }
}
