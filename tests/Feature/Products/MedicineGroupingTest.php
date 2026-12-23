<?php

namespace Tests\Feature\Products;

use App\Models\Company;
use App\Models\Concentration;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Models\ProductType;
use App\Services\MedicineGrouping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicineGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_composition_is_grouped_within_a_company_without_combining_products(): void
    {
        $company = Company::factory()->create();
        $type = ProductType::whereCompanyId($company->id)->whereCode('MEDICINE')->sole();
        $form = PharmaceuticalForm::whereCompanyId($company->id)->firstOrFail();
        $strength = Concentration::whereCompanyId($company->id)->firstOrFail();
        $variants = collect(['Zinc', '  zinc  '])->map(function ($ingredient) use ($company, $type, $form, $strength) {
            $product = Product::factory()->for($company)->create(['product_type_id' => $type->id]);
            $variant = $product->variants()->create(['company_id' => $company->id, 'name' => 'Principal', 'sku' => uniqid(), 'is_default' => true, 'pharmaceutical_form_id' => $form->id]);
            $variant->components()->create(['ingredient' => $ingredient, 'concentration_id' => $strength->id]);
            app(MedicineGrouping::class)->sync($variant);
            return $variant->refresh();
        });
        $this->assertNotNull($variants[0]->medicine_formulation_id);
        $this->assertSame($variants[0]->medicine_formulation_id, $variants[1]->medicine_formulation_id);
        $this->assertNotSame($variants[0]->product_id, $variants[1]->product_id);
        $this->assertDatabaseCount('medicine_groups', 1);
        $this->assertDatabaseCount('medicine_formulations', 1);
        $other = Company::factory()->create();
        $this->assertNull(app(MedicineGrouping::class)->source($variants[0]->medicine_formulation_id, $other->id));
        $this->assertCount(1, app(MedicineGrouping::class)->options($company->id));
    }
}
