<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\DocumentShareLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->root = User::factory()->create(['role' => 'root']);
        $this->actingAs($this->root);
    }

    public function test_a_replaced_file_keeps_the_old_version_and_gets_a_random_name(): void
    {
        $document = $this->upload('Schema rete');
        $first = $document->latestVersion->path;
        $this->assertStringNotContainsString('schema', $first);

        $this->post(route('documents.versions.store', $document), ['file' => UploadedFile::fake()->createWithContent('b.txt', 'due')])->assertSessionHasNoErrors();

        $this->assertSame(['active', 'superseded'], $document->versions()->get()->map(fn ($version) => $version->status->value)->all());
        Storage::disk('local')->assertExists($first);
        $this->get(route('documents.show', $document))->assertOk()->assertSee('Versione 2');
    }

    public function test_a_file_of_a_type_not_allowed_or_in_disguise_is_refused(): void
    {
        $this->post(route('documents.upload.store'), ['title' => 'X', 'type' => 'other', 'file' => UploadedFile::fake()->createWithContent('a.php', '<?php echo 1;')])->assertSessionHasErrors('file');
        // Un file vero, non finto: il tipo deve venire dal contenuto e non dal nome.
        $path = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, '<?php echo 1;');
        $this->post(route('documents.upload.store'), ['title' => 'X', 'type' => 'other', 'file' => new UploadedFile($path, 'a.pdf', 'application/pdf', null, true)])->assertSessionHasErrors('file');

        $this->assertSame(0, Document::query()->count());
    }

    public function test_folders_tags_and_filters(): void
    {
        $this->post(route('document-folders.store'), ['name' => 'Tecnica'])->assertSessionHasNoErrors();
        $parent = DocumentFolder::query()->sole();
        $this->post(route('document-folders.store'), ['name' => 'Tecnica'])->assertSessionHasErrors('name');
        $this->post(route('document-folders.store'), ['name' => 'Reti', 'parent_id' => $parent->id])->assertSessionHasNoErrors();
        $child = DocumentFolder::query()->where('name', 'Reti')->sole();

        $this->put(route('document-folders.update', $parent), ['name' => 'Tecnica', 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
        $this->delete(route('document-folders.destroy', $parent))->assertSessionHasErrors('folder');

        $document = $this->upload('Schema');
        $this->put(route('documents.update', $document), ['title' => 'Schema', 'document_folder_id' => $child->id, 'tags' => 'Rete, urgente, rete'])->assertSessionHasNoErrors();

        $this->assertSame(['rete', 'urgente'], $document->tags()->pluck('name')->all());
        $this->get(route('documents.index', ['folder_id' => $child->id, 'tag' => 'urgente']))->assertOk()->assertSee('Schema');
        $this->get(route('document-folders.index'))->assertOk()->assertSee('Tecnica / Reti');
    }

    public function test_linking_by_code_shows_the_file_in_the_customer_record(): void
    {
        $customer = Customer::factory()->create();
        $document = $this->upload('Verbale');

        $this->post(route('documents.links.store', $document), ['type' => 'customer', 'code' => 'NON-ESISTE'])->assertSessionHasErrors('code');
        $this->post(route('documents.links.store', $document), ['type' => 'customer', 'code' => $customer->code])->assertSessionHasNoErrors();

        $this->assertSame($customer->id, $document->refresh()->customer_id);
        $this->get(route('documents.show', $document))->assertSee($customer->name);
        $this->get(route('clients.record.show', $customer))->assertSee('Verbale');
    }

    public function test_a_share_link_needs_its_password_and_stops_when_revoked_or_expired(): void
    {
        $document = $this->upload('Manuale');
        $url = $this->post(route('documents.shares.store', $document), ['days' => 7, 'password' => 'segretissima'])->getSession()->get('share_url');
        $link = DocumentShareLink::query()->sole();
        $this->assertNotSame(basename($url), $link->token_hash);
        $this->assertNotSame('segretissima', $link->password);
        auth()->logout();

        $this->get($url)->assertOk()->assertSee('Password');
        $this->post($url, ['password' => 'sbagliata'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'segretissima'])->assertOk()->assertDownload('manuale.txt');
        $this->assertSame(1, $link->refresh()->downloads);

        $link->update(['expires_at' => now()->subMinute()]);
        $this->get($url)->assertNotFound();
        $link->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->post($url, ['password' => 'segretissima'])->assertNotFound();
    }

    public function test_organising_and_sharing_need_their_permissions(): void
    {
        $document = $this->upload('Riservato');
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('documents.show', $document))->assertForbidden();
        $this->post(route('documents.shares.store', $document), ['days' => 7])->assertForbidden();
        $this->put(route('documents.update', $document), ['title' => 'x'])->assertForbidden();
        $this->get(route('document-folders.index'))->assertForbidden();
    }

    private function upload(string $title): Document
    {
        $this->post(route('documents.upload.store'), ['title' => $title, 'type' => 'other', 'file' => UploadedFile::fake()->createWithContent('a.txt', 'uno')])->assertSessionHasNoErrors();

        return Document::query()->where('title', $title)->sole()->load('latestVersion');
    }
}
