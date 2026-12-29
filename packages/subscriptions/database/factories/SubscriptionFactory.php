<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Support\Sales\LineCalculator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Subscriptions\Models\Subscription;

/** @extends Factory<Subscription> */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'number' => 'ABB-'.fake()->unique()->numerify('T####'),
            'customer_id' => Customer::factory()->state(['status' => 'active']),
            'name' => 'Assistenza',
            'status' => 'active',
            'period' => 'monthly',
            'start_date' => today(),
            'next_billing_date' => today(),
            'billing_anchor_day' => today()->day,
        ];
    }

    /** Con una riga di un pezzo al prezzo indicato, IVA 22%. */
    public function priced(string $price = '100'): static
    {
        return $this->afterCreating(function (Subscription $subscription) use ($price): void {
            $subscription->saveTotals((new LineCalculator)->calculate([[
                'description' => 'Canone', 'quantity' => '1', 'unit_price' => $price, 'discount_percent' => '0',
                'tax_rate' => '22', 'tax_natura' => null, 'tax_esigibilita' => 'I',
            ]]));
        });
    }
}
