<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Upload manuale di un documento (schema funzionale, ordine scansionato, ...)
 * e "documenti non associati" - un documento può esistere senza cliente,
 * associato più tardi, come nel vecchio archivio.
 */
class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-document-upload-'.Str::uuid();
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

    public function test_it_uploads_a_document_directly_associated_to_a_customer_and_archives_it(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $user = $this->userWith('documents.create', 'documents.view');

        $response = $this->actingAs($user)->post(route('documents.upload.store'), [
            'title' => 'Schema rete sede centrale',
            'type' => 'network_diagram',
            'customer_id' => $customer->id,
            'file' => UploadedFile::fake()->createWithContent('schema.png', 'PNGDATA'),
        ]);

        $response->assertRedirect(route('documents.index'));
        $this->assertDatabaseHas('documents', ['title' => 'Schema rete sede centrale', 'type' => 'network_diagram', 'customer_id' => $customer->id]);

        $document = Document::query()->where('title', 'Schema rete sede centrale')->firstOrFail();
        $version = $document->versions()->firstOrFail();
        $this->assertNotNull($version->customer_folder_item_id);
        $this->assertSame('Schemi funzionali', $version->folderItem->parent->parent->name);
    }

    public function test_it_uploads_a_document_without_a_customer_and_lists_it_as_unassigned(): void
    {
        Storage::fake('local');
        $user = $this->userWith('documents.create', 'documents.view');

        $this->actingAs($user)->post(route('documents.upload.store'), [
            'title' => 'Ordine fornitore XYZ',
            'type' => 'purchase_order',
            'file' => UploadedFile::fake()->createWithContent('ordine.pdf', '%PDF-1.4 test'),
        ])->assertRedirect(route('documents.index'));

        $document = Document::query()->where('title', 'Ordine fornitore XYZ')->firstOrFail();
        $this->assertNull($document->customer_id);
        $this->assertNull($document->versions()->first()->customer_folder_item_id);

        $this->actingAs($user)->get(route('documents.unassigned'))->assertOk()->assertSee('Ordine fornitore XYZ');
    }

    public function test_associating_an_unassigned_document_archives_it_in_the_customer_folders(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $user = $this->userWith('documents.create', 'documents.view');

        $this->actingAs($user)->post(route('documents.upload.store'), [
            'title' => 'Schema da associare',
            'type' => 'network_diagram',
            'file' => UploadedFile::fake()->createWithContent('schema.png', 'PNGDATA'),
        ]);
        $document = Document::query()->where('title', 'Schema da associare')->firstOrFail();

        $this->actingAs($user)->post(route('documents.associate', $document), [
            'customer_id' => $customer->id,
        ])->assertRedirect(route('documents.unassigned'));

        $document->refresh();
        $this->assertSame($customer->id, $document->customer_id);
        $version = $document->versions()->firstOrFail();
        $this->assertNotNull($version->customer_folder_item_id);
        $this->assertSame($customer->id, $version->folderItem->customer_id);
    }

    public function test_associating_a_site_from_another_customer_is_rejected(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $otherSite = CustomerSite::factory()->create();
        $user = $this->userWith('documents.create');

        $this->actingAs($user)->post(route('documents.upload.store'), [
            'title' => 'Doc',
            'type' => 'other',
            'file' => UploadedFile::fake()->createWithContent('f.pdf', '%PDF-1.4'),
        ]);
        $document = Document::query()->where('title', 'Doc')->firstOrFail();

        $this->actingAs($user)->post(route('documents.associate', $document), [
            'customer_id' => $customer->id,
            'customer_site_id' => $otherSite->id,
        ])->assertSessionHasErrors('customer_site_id');
    }
}
