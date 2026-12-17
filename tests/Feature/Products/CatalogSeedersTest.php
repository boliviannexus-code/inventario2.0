<?php

namespace Tests\Feature\Products;

use App\Models\Company;
use App\Models\Product;
use Database\Seeders\ProductTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogs_can_be_seeded_without_creating_or_reclassifying_products(): void
    {
        $company = Company::factory()->create();
        $this->seed();
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseHas('product_types', ['company_id' => $company->id, 'code' => 'MEDICINE']);
        $this->assertDatabaseHas('pharmaceutical_forms', ['company_id' => $company->id, 'name' => 'Comprimido']);
        $this->assertDatabaseHas('concentrations', ['company_id' => $company->id, 'name' => '300 mg']);

        $product = Product::factory()->recycle($company)->withLegacyDetails(['liname_code' => 'J0501'])->create(['product_type_id' => null]);
        $this->seed(ProductTypeSeeder::class);
        $this->assertNull($product->refresh()->product_type_id);
    }
}
