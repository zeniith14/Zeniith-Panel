<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerFiscalDataTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, bool}> */
    public static function values(): array
    {
        return [
            'partita IVA italiana' => ['vat_number', 'IT99900000001', true],
            'partita IVA estera' => ['vat_number', 'DE999000001', true],
            'parola' => ['vat_number', 'abc', false],
            'italiana corta' => ['vat_number', 'IT123', false],
            'codice di persona' => ['fiscal_code', 'RSSMRA80A01H501U', true],
            'codice di società' => ['fiscal_code', '99900000001', true],
            'due lettere' => ['fiscal_code', 'xx', false],
        ];
    }

    #[DataProvider('values')]
    public function test_vat_number_and_fiscal_code_are_checked(string $field, string $value, bool $valid): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'root']))
            ->post(route('clients.store'), ['name' => 'Cliente di prova', $field => $value]);

        $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors($field);
    }

    public function test_old_wrong_data_does_not_block_other_changes(): void
    {
        $customer = Customer::factory()->create(['vat_number' => 'abc', 'fiscal_code' => null]);
        $this->actingAs(User::factory()->create(['role' => 'root']));

        $this->put(route('clients.update', $customer), ['name' => 'Nuovo nome', 'vat_number' => 'abc'])->assertSessionHasNoErrors();
        $this->put(route('clients.update', $customer), ['name' => 'Nuovo nome', 'vat_number' => 'def'])->assertSessionHasErrors('vat_number');
    }

    public function test_the_form_says_what_is_wrong(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));

        $this->from(route('clients.create'))->followingRedirects()
            ->post(route('clients.store'), ['name' => 'Cliente di prova', 'vat_number' => 'abc'])
            ->assertSee('partita IVA non è valida', false);
    }
}
