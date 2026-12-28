<?php

namespace Tests\Feature;

use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentPlaceholdersControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_it_is_forbidden_without_permission(): void
    {
        $this->actingAs(User::factory()->create())->get(route('settings.document-placeholders.index'))->assertForbidden();
    }

    public function test_it_creates_a_manual_placeholder(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.document-placeholders.store'), [
            'key' => 'quote.installation_notes', 'category' => 'quote', 'label' => 'Note installazione', 'is_manual' => '1',
        ])->assertRedirect(route('settings.document-placeholders.index'));

        $this->assertDatabaseHas('document_placeholders', ['key' => 'quote.installation_notes', 'source' => 'quote.installation_notes', 'is_manual' => 1]);
    }

    public function test_it_creates_a_calculated_placeholder_with_a_valid_formula(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.document-placeholders.store'), [
            'key' => 'quote.total', 'category' => 'quote', 'label' => 'Totale',
            'calc_formula' => 'offer.monthly_price * quote.months',
        ])->assertRedirect(route('settings.document-placeholders.index'));

        $this->assertDatabaseHas('document_placeholders', ['key' => 'quote.total', 'calc_formula' => 'offer.monthly_price * quote.months']);
    }

    public function test_a_malformed_formula_is_rejected(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.document-placeholders.store'), [
            'key' => 'quote.total', 'category' => 'quote', 'label' => 'Totale',
            'calc_formula' => 'offer.monthly_price * (',
        ])->assertSessionHasErrors('calc_formula');

        $this->assertDatabaseMissing('document_placeholders', ['key' => 'quote.total']);
    }

    public function test_a_formula_cannot_reference_its_own_key(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.document-placeholders.store'), [
            'key' => 'quote.total', 'category' => 'quote', 'label' => 'Totale',
            'calc_formula' => 'quote.total + 1',
        ])->assertSessionHasErrors('calc_formula');
    }

    public function test_an_invalid_key_format_is_rejected(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.document-placeholders.store'), [
            'key' => 'NotValid Key', 'category' => 'quote', 'label' => 'X',
        ])->assertSessionHasErrors('key');
    }

    public function test_it_updates_and_deletes_an_unused_placeholder(): void
    {
        $user = $this->userWith('documents.templates_manage');
        $placeholder = DocumentPlaceholder::query()->create([
            'key' => 'quote.custom_field', 'category' => 'quote', 'label' => 'Campo', 'source' => 'quote.custom_field', 'is_manual' => true,
        ]);

        $this->actingAs($user)->put(route('settings.document-placeholders.update', $placeholder), [
            'key' => 'quote.custom_field', 'category' => 'quote', 'label' => 'Campo aggiornato', 'is_manual' => '1', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame('Campo aggiornato', $placeholder->fresh()->label);

        $this->actingAs($user)->delete(route('settings.document-placeholders.destroy', $placeholder))->assertRedirect();
        $this->assertDatabaseMissing('document_placeholders', ['id' => $placeholder->id]);
    }

    public function test_a_placeholder_used_by_a_template_cannot_be_deleted(): void
    {
        $user = $this->userWith('documents.templates_manage');
        $placeholder = DocumentPlaceholder::query()->create([
            'key' => 'quote.custom_field', 'category' => 'quote', 'label' => 'Campo', 'source' => 'quote.custom_field', 'is_manual' => true,
        ]);
        DocumentTemplate::factory()->create(['body' => '<p>{{quote.custom_field}}</p>']);

        $this->actingAs($user)->delete(route('settings.document-placeholders.destroy', $placeholder))->assertStatus(409);
        $this->assertDatabaseHas('document_placeholders', ['id' => $placeholder->id]);
    }

    public function test_a_duplicate_key_is_rejected(): void
    {
        $user = $this->userWith('documents.templates_manage');
        DocumentPlaceholder::query()->create(['key' => 'quote.dup', 'category' => 'quote', 'label' => 'X', 'source' => 'quote.dup']);

        $this->actingAs($user)->post(route('settings.document-placeholders.store'), [
            'key' => 'quote.dup', 'category' => 'quote', 'label' => 'Y',
        ])->assertSessionHasErrors('key');
    }
}
