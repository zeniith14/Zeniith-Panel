<?php

namespace Tests\Feature;

use App\Mail\DocumentVersionMail;
use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Services\Documents\ContractGeneratorService;
use App\Support\Documents\ContractGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentEmailTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-document-email-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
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

    public function test_it_emails_the_document_version_as_an_attachment(): void
    {
        Storage::fake('local');
        Mail::fake();

        $site = CustomerSite::factory()->create();
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id]);
        $assignment = SiteAssignment::factory()->create([
            'customer_site_id' => $site->id,
            'service_plan_id' => ServicePlan::factory()->create()->id,
            'ip_assignment_id' => $ip->id,
        ]);
        $version = app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(DocumentTemplate::factory()->create(), $assignment, User::factory()->create()));

        $user = $this->userWith('documents.view', 'documents.create');
        $response = $this->actingAs($user)->post(route('documents.versions.email', [$version->document, $version]), [
            'to' => 'cliente@example.com',
        ]);

        $response->assertRedirect();
        Mail::assertSent(DocumentVersionMail::class, fn (DocumentVersionMail $mail) => $mail->hasTo('cliente@example.com') && $mail->version->id === $version->id);
    }

    public function test_it_requires_the_documents_create_permission(): void
    {
        Storage::fake('local');
        Mail::fake();

        $site = CustomerSite::factory()->create();
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id]);
        $assignment = SiteAssignment::factory()->create([
            'customer_site_id' => $site->id,
            'service_plan_id' => ServicePlan::factory()->create()->id,
            'ip_assignment_id' => $ip->id,
        ]);
        $version = app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(DocumentTemplate::factory()->create(), $assignment, User::factory()->create()));

        $this->actingAs(User::factory()->create())->post(route('documents.versions.email', [$version->document, $version]), [
            'to' => 'cliente@example.com',
        ])->assertForbidden();

        Mail::assertNothingSent();
    }
}
