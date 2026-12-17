<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'company_id' => Company::factory(),
            'category_id' => Category::factory(),
            'description' => fake()->optional()->sentence(),
            'active' => true,
        ];
    }

    public function withLegacyDetails(array $details): static
    {
        return $this->afterCreating(function (Product $product) use ($details) {
            $product->legacyDetail()->forceCreate(['company_id' => $product->company_id] + $details);
        });
    }
}
