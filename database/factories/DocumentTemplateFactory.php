<?php

namespace Database\Factories;

use App\Models\DocumentTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentTemplate>
 */
class DocumentTemplateFactory extends Factory
{
    protected $model = DocumentTemplate::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'slug' => fake()->unique()->slug(3),
            'contract_type' => 'connectivity',
            'body' => '<p>Contratto {{document.number}} per {{customer.name}} - sede {{site.name}} - offerta {{offer.name}}</p>',
            'is_active' => true,
        ];
    }
}
