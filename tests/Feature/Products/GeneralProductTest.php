<?php

namespace Tests\Feature\Products;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class GeneralProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_only_stores_shared_fields(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        foreach (['products.view','products.create','products.update'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user);
        $this->assertEqualsCanonicalizing(['id','company_id','product_type_id','category_id','brand_id','manufacturer_id',
            'name','description','image','active','created_at','updated_at','deleted_at'], Schema::getColumnListing('products'));
        $data = ['name'=>'Producto general','category_id'=>Category::factory()->for($user->company)->create()->id,
            'product_type_id'=>ProductType::whereCompanyId($user->company_id)->whereCode('STANDARD')->sole()->id,'active'=>false];
        $this->postJson(route('api.v1.products.store'),$data)->assertCreated()->assertJsonPath('data.active',false)
            ->assertJsonMissingPath('data.barcode')->assertJsonMissingPath('data.sale_price');
        $product = Product::sole();
        $this->get(route('products.show',$product))->assertOk()->assertSee('Producto general');
        $this->getJson(route('datatables.products'))->assertJsonMissingPath('error')->assertJsonCount(1,'data');
        $this->putJson(route('api.v1.products.update',$product), ['active'=>true]+$data)->assertOk()->assertJsonPath('data.active',true);
        $this->assertDatabaseCount('legacy_product_details',0);
        $this->assertDatabaseCount('inventory_movements',0);
    }
}
