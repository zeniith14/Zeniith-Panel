<?php

namespace Database\Factories;

use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteAssignment>
 */
class SiteAssignmentFactory extends Factory
{
    protected $model = SiteAssignment::class;

    /**
     * Catalogo servizi tipici di un ISP, con relativa etichetta commerciale.
     */
    public const SERVICE_CATALOG = [
        'FTTH' => 'Connessione FTTH',
        'FWA' => 'Connessione FWA (radio)',
        'STATIC_IP' => 'IP Statico',
        'VOIP' => 'Linea VoIP',
        'BACKUP_4G' => 'Backup 4G/5G',
        'HOSTING' => 'Hosting & Email',
    ];

    public function definition(): array
    {
        $type = fake()->randomElement(array_keys(self::SERVICE_CATALOG));
        $status = fake()->randomElement([
            'active', 'active', 'active', 'active',
            'provisioning', 'validating', 'pending', 'suspended', 'error',
        ]);

        return [
            'customer_site_id' => CustomerSite::factory(),
            'service_type' => $type,
            'label' => self::SERVICE_CATALOG[$type],
            'status' => $status,
            'activated_at' => in_array($status, ['active', 'suspended'], true)
                ? fake()->dateTimeBetween('-1 year', '-1 week')
                : null,
            'notes' => fake()->boolean(20) ? fake()->sentence() : null,
        ];
    }
}
