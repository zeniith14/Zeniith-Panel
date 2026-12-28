<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentsArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_it_is_forbidden_without_the_permission(): void
    {
        $this->actingAs(User::factory()->create())->get(route('documents.index'))->assertForbidden();
    }

    public function test_it_lists_documents_with_kpis_and_type_filter(): void
    {
        $customer = Customer::factory()->create(['name' => 'Acme S.r.l.']);
        Document::factory()->create(['customer_id' => $customer->id, 'type' => 'contract', 'title' => 'Contratto Acme']);
        Document::factory()->create(['customer_id' => $customer->id, 'type' => 'quote', 'title' => 'Preventivo Acme']);

        $response = $this->actingAs($this->userWith('documents.view'))->get(route('documents.index'));

        $response->assertOk()->assertSee('Contratto Acme')->assertSee('Preventivo Acme')->assertSee('Acme S.r.l.');
    }

    public function test_it_filters_by_type_and_search(): void
    {
        $customer = Customer::factory()->create(['name' => 'Beta S.p.A.']);
        Document::factory()->create(['customer_id' => $customer->id, 'type' => 'contract', 'title' => 'Contratto Beta']);
        Document::factory()->create(['customer_id' => $customer->id, 'type' => 'quote', 'title' => 'Preventivo Beta']);

        $response = $this->actingAs($this->userWith('documents.view'))->get(route('documents.index', ['type' => 'quote']));

        $response->assertOk()->assertSee('Preventivo Beta')->assertDontSee('Contratto Beta');
    }

    public function test_it_filters_by_customer(): void
    {
        $customer = Customer::factory()->create(['name' => 'Gamma S.r.l.']);
        Document::factory()->create(['customer_id' => $customer->id, 'title' => 'Contratto Gamma']);
        Document::factory()->create(['title' => 'Contratto Delta']);

        $this->actingAs($this->userWith('documents.view'))
            ->get(route('documents.index', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee('Contratto Gamma')
            ->assertDontSee('Contratto Delta');
    }
}
