<?php

namespace Tests\Feature;

use App\Models\Customer;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DaneaCustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_bank_details_are_encrypted_at_rest_but_readable_through_the_model(): void
    {
        $customer = Customer::factory()->create();
        $ibanInChiaro = 'IBAN IT60X0542811101000000123456 - Banca Intesa';

        $profile = $customer->daneaProfile()->create([
            'danea_internal_id' => 1,
            'danea_code' => 'TESTBANK',
            'name' => 'Cliente Test',
            'is_customer' => true,
            'is_supplier' => false,
            'default_bank_details' => $ibanInChiaro,
            'default_withholding_tax' => false,
            'send_documents_by_email' => false,
            'temporary_deleted' => false,
            'source_synced_at' => now(),
        ]);

        // Attraverso il model (cast 'encrypted'), il dato torna leggibile normalmente.
        $this->assertSame($ibanInChiaro, $profile->fresh()->default_bank_details);

        // Nella colonna grezza del database non deve mai comparire in chiaro.
        $rawValue = DB::table('danea_customer_profiles')
            ->where('id', $profile->id)
            ->value('default_bank_details');

        $this->assertStringNotContainsString('IT60X0542811101000000123456', $rawValue);
    }

    public function test_bank_details_can_be_null(): void
    {
        $customer = Customer::factory()->create();

        $profile = $customer->daneaProfile()->create([
            'danea_internal_id' => 2,
            'danea_code' => 'TESTNULL',
            'name' => 'Cliente Senza Banca',
            'is_customer' => true,
            'is_supplier' => false,
            'default_bank_details' => null,
            'default_withholding_tax' => false,
            'send_documents_by_email' => false,
            'temporary_deleted' => false,
            'source_synced_at' => now(),
        ]);

        $this->assertNull($profile->fresh()->default_bank_details);
    }

    public function test_daneacustomerprofile_factory_produces_a_valid_model(): void
    {
        $profile = DaneaCustomerProfile::factory()->create();

        $this->assertInstanceOf(DaneaCustomerProfile::class, $profile->fresh());
    }
}
