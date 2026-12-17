<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CategoryProductTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_is_scoped_and_reseeding_preserves_custom_links(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        $user->givePermissionTo(Permission::findOrCreate('categories.update'));
        $this->actingAs($user);
        $this->seed(CategorySeeder::class);
        $categories = Category::whereCompanyId($user->company_id)->get()->keyBy('name');
        $this->assertCount(29, $categories->whereNull('parent_id'));
        $this->assertEmpty($categories->whereNull('parent_id')->load('productTypes')->filter(fn ($c) => $c->productTypes->isEmpty()));
        $this->assertEqualsCanonicalizing(['STANDARD', 'COSMETIC'], $categories['Cuidado personal']->productTypes->pluck('code')->all());
        $this->assertFalse($categories['Higiene bucal']->productTypes()->exists());
        $parent = $categories['Cuidado personal'];
        $this->get(route('categories.edit', $parent))->assertOk()->assertSee('product_type_ids[]', false);
        $foreign = ProductType::whereCompanyId(Company::factory()->create()->id)->first();
        $this->putJson(route('categories.update', $parent), ['name' => $parent->name, 'product_type_ids' => [$foreign->id]])->assertJsonValidationErrors('product_type_ids.0');
        $type = $parent->productTypes->first();
        $this->put(route('categories.update', $parent), ['name' => $parent->name, 'product_type_ids' => [$type->id]])->assertSessionHasNoErrors();
        $this->seed(CategorySeeder::class);
        $this->assertSame($type->id, $parent->productTypes()->sole()->id);
    }

    public function test_product_stores_the_most_specific_selection_and_validates_the_root(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        foreach (['products.create', 'products.update', 'categories.create', 'categories.update'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user);
        $types = ProductType::whereCompanyId($user->company_id)->pluck('id', 'code');
        $this->post(route('categories.store'), ['name' => 'Salud', 'product_type_ids' => [$types['MEDICINE']]])->assertSessionHasNoErrors();
        $parent = Category::whereCompanyId($user->company_id)->whereName('Salud')->sole();
        $child = Category::factory()->for($user->company)->create(['parent_id' => $parent->id]);
        $other = Category::factory()->for($user->company)->create();
        $data = ['name' => 'Prueba', 'category_id' => $parent->id, 'subcategory_id' => $child->id, 'product_type_id' => $types['MEDICINE']];
        $this->postJson(route('products.store'), ['category_id' => $other->id] + $data)->assertJsonValidationErrors('subcategory_id');
        $this->postJson(route('products.store'), ['product_type_id' => $types['SERVICE']] + $data)->assertJsonValidationErrors('category_id');
        $this->postJson(route('api.v1.products.store'), ['name' => 'Otro', 'category_id' => $child->id, 'product_type_id' => $types['STANDARD']])->assertUnprocessable()->assertJsonValidationErrors('category_id', 'data');
        $this->assertDatabaseCount('products', 0);
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertSame($child->id, $product->category_id);
        $this->get(route('products.edit', $product))->assertOk()
            ->assertSee('name="subcategory_id"', false)->assertSee('data-selected="'.$parent->id.'"', false)->assertSee('data-selected="'.$child->id.'"', false);
        $this->putJson(route('categories.update', $parent), ['name' => 'Salud', 'product_type_ids' => [$types['SERVICE']]])->assertJsonValidationErrors('product_type_ids');
        $this->assertSame($types['MEDICINE'], $parent->productTypes()->sole()->id);
        $this->put(route('products.update', $product), ['subcategory_id' => null] + $data)->assertSessionHasNoErrors();
        $this->assertSame($parent->id,$product->refresh()->category_id);
    }
}
