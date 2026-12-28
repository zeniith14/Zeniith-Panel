<?php

namespace Database\Factories;

use App\Models\CustomerSite;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    protected $model = WorkOrder::class;

    public const TITLES = [
        'Installazione FTTH',
        'Sopralluogo tecnico',
        'Sostituzione ONT/router',
        'Attivazione IP statico',
        'Manutenzione antenna FWA',
        'Verifica linea VoIP',
        'Riparazione guasto',
        'Potenziamento banda',
    ];

    public const TECHNICIANS = [
        'Marco Ferrari', 'Luca Bianchi', 'Sara Greco', 'Antonio De Luca', 'Chiara Ricci',
    ];

    public function definition(): array
    {
        // Distribuisce gli interventi nel mese corrente (passati e futuri).
        $start = fake()->dateTimeBetween('-15 days', '+15 days');
        $start->setTime(fake()->numberBetween(8, 17), fake()->randomElement([0, 15, 30, 45]));
        $end = (clone $start)->modify('+'.fake()->randomElement([60, 90, 120, 180]).' minutes');

        $status = $start < now()
            ? fake()->randomElement(['completed', 'completed', 'cancelled'])
            : fake()->randomElement(['scheduled', 'scheduled', 'in_progress']);

        return [
            'customer_site_id' => CustomerSite::factory(),
            'title' => fake()->randomElement(self::TITLES),
            'description' => fake()->boolean(50) ? fake()->sentence(12) : null,
            'scheduled_start' => $start,
            'scheduled_end' => $end,
            'status' => $status,
            'technician_name' => fake()->randomElement(self::TECHNICIANS),
        ];
    }
}
