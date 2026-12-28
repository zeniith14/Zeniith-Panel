<?php

namespace Tests\Feature;

use App\Models\ContractSection;
use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractSectionsControllerTest extends TestCase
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
        $this->actingAs(User::factory()->create())->get(route('settings.contract-sections.index'))->assertForbidden();
    }

    public function test_it_creates_updates_and_deletes_a_section(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.contract-sections.store'), [
            'title' => 'Condizioni generali', 'slug' => 'condizioni-generali', 'body' => '<p>{{customer.name}}</p>',
        ])->assertRedirect(route('settings.contract-sections.index'));
        $section = ContractSection::query()->where('slug', 'condizioni-generali')->firstOrFail();

        $this->actingAs($user)->put(route('settings.contract-sections.update', $section), [
            'title' => 'Condizioni generali v2', 'slug' => 'condizioni-generali', 'body' => '<p>{{customer.name}} v2</p>', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame('Condizioni generali v2', $section->fresh()->title);

        $this->actingAs($user)->delete(route('settings.contract-sections.destroy', $section))->assertRedirect();
        $this->assertDatabaseMissing('contract_sections', ['id' => $section->id]);
    }

    public function test_an_unknown_placeholder_in_a_section_is_rejected(): void
    {
        $user = $this->userWith('documents.templates_manage');

        $this->actingAs($user)->post(route('settings.contract-sections.store'), [
            'title' => 'X', 'slug' => 'x', 'body' => '<p>{{nope.field}}</p>',
        ])->assertSessionHasErrors('body');
    }

    public function test_a_section_used_by_a_template_cannot_be_deleted(): void
    {
        $user = $this->userWith('documents.templates_manage');
        $section = ContractSection::factory()->create();
        $template = DocumentTemplate::factory()->create();
        $template->sections()->attach($section->id, ['sort_order' => 0]);

        $this->actingAs($user)->delete(route('settings.contract-sections.destroy', $section))->assertStatus(409);
        $this->assertDatabaseHas('contract_sections', ['id' => $section->id]);
    }

    public function test_a_template_can_be_composed_from_sections_in_order(): void
    {
        $user = $this->userWith('documents.templates_manage');
        $first = ContractSection::factory()->create(['slug' => 'prima', 'body' => '<p>Prima</p>']);
        $second = ContractSection::factory()->create(['slug' => 'seconda', 'body' => '<p>Seconda</p>']);
        $template = DocumentTemplate::factory()->create(['body' => '<h1>Intro</h1>']);

        $this->actingAs($user)->put(route('document-templates.update', $template), [
            'name' => $template->name, 'slug' => $template->slug, 'contract_type' => $template->contract_type,
            'body' => $template->body, 'sections' => 'seconda,prima',
        ])->assertRedirect();

        $ordered = $template->fresh()->sections;
        $this->assertSame(['seconda', 'prima'], $ordered->pluck('slug')->all());
    }
}
