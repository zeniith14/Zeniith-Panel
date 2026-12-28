<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\DaneaSync\Support\DaneaLink;
use Tests\TestCase;

/** Un'installazione che ha già i codici Danea li ritrova tutti nella tabella dei collegamenti. */
class MoveDaneaColumnsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_danea_codes_are_moved_and_the_columns_removed(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('danea_code', 50)->nullable()->unique();
            $table->unsignedBigInteger('danea_internal_id')->nullable()->index();
            $table->string('danea_extra1')->nullable();
            $table->boolean('has_connectivity_services')->default(false)->index();
            $table->timestamp('danea_synced_at')->nullable();
            $table->timestamp('danea_excluded_at')->nullable();
        });
        Schema::table('customer_sites', function (Blueprint $table): void {
            $table->string('danea_site_key')->nullable();
            $table->string('danea_destination_id')->nullable();
            $table->json('danea_data')->nullable();
            $table->timestamp('danea_synced_at')->nullable();
            $table->timestamp('danea_excluded_at')->nullable();
            $table->unique(['customer_id', 'danea_site_key']);
        });
        $linked = Customer::factory()->create();
        $manual = Customer::factory()->create();
        $site = CustomerSite::factory()->for($linked)->create();
        DB::table('customers')->where('id', $linked->id)->update([
            'danea_code' => '00042', 'danea_internal_id' => 42, 'danea_extra1' => 'ZENIITH', 'has_connectivity_services' => true, 'danea_synced_at' => '2026-01-02 03:04:05',
        ]);
        DB::table('customer_sites')->where('id', $site->id)->update([
            'danea_site_key' => 'destination:7', 'danea_destination_id' => '7', 'danea_data' => '{"Nome":"Deposito"}', 'danea_excluded_at' => '2026-02-02 00:00:00',
        ]);

        (require database_path('migrations/2026_12_28_220400_move_danea_columns_to_external_identifiers.php'))->up();

        $link = DaneaLink::of($linked);
        $this->assertSame('00042', $link->external_code);
        $this->assertSame([42, 'ZENIITH', true], [$link->data['internal_id'], $link->data['extra1'], (bool) $link->data['connectivity']]);
        $this->assertSame('2026-01-02 03:04:05', $link->synced_at->toDateTimeString());
        $this->assertNull(DaneaLink::of($manual));
        $siteLink = DaneaLink::of($site);
        $this->assertSame(DaneaLink::siteId($linked, 'destination:7'), $siteLink->external_code);
        $this->assertSame(['7', ['Nome' => 'Deposito']], [$siteLink->data['destination_id'], $siteLink->data['fields']]);
        $this->assertNotNull($siteLink->removed_at);
        $this->assertFalse(Schema::hasColumn('customers', 'danea_code'));
        $this->assertFalse(Schema::hasColumn('customer_sites', 'danea_site_key'));
    }
}
