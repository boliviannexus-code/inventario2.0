<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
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
            ->assertSee('name="subcategory_ids[]" multiple', false)->assertSee('data-selected="'.$parent->id.'"', false)
            ->assertSee('data-selected="['.$child->id.']"', false);
        $this->putJson(route('categories.update', $parent), ['name' => 'Salud', 'product_type_ids' => [$types['SERVICE']]])->assertJsonValidationErrors('product_type_ids');
        $this->assertSame($types['MEDICINE'], $parent->productTypes()->sole()->id);
        $this->put(route('products.update', $product), ['subcategory_id' => null] + $data)->assertSessionHasNoErrors();
        $this->assertSame($parent->id,$product->refresh()->category_id);
    }

    public function test_multiple_subcategories_are_synced_and_stock_is_counted_once(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        foreach (['products.create', 'products.view', 'products.update', 'inventory.view', 'categories.create', 'categories.delete', 'categories.update', 'pos.access'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user);
        $root = Category::factory()->for($user->company)->create(['name' => 'Salud']);
        $one = Category::factory()->for($user->company)->create(['parent_id' => $root->id, 'name' => 'Dolor']);
        $two = Category::factory()->for($user->company)->create(['parent_id' => $root->id, 'name' => 'Fiebre']);
        $other = Category::factory()->for($user->company)->create();
        $wrong = Category::factory()->for($user->company)->create(['parent_id' => $other->id]);
        $foreign = Category::factory()->create();
        $inactive = Category::factory()->for($user->company)->create(['parent_id' => $root->id, 'active' => false]);
        $data = ['name' => 'Producto prueba', 'category_id' => $root->id,
            'product_type_id' => ProductType::whereCompanyId($user->company_id)->whereCode('STANDARD')->sole()->id,
            'variant' => ['base_id' => MeasurementUnit::factory()->for($user->company)->create()->id, 'price' => 5],
            'subcategory_ids' => [$one->id, $two->id]];
        foreach ([$wrong, $foreign, $inactive, $one] as $invalid) {
            $this->postJson(route('products.store'), ['subcategory_ids' => [$one->id, $invalid->id]] + $data)->assertUnprocessable();
        }
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertSame($data['subcategory_ids'], $product->subcategoryIds());
        $this->get(route('products.show', $product))->assertOk()->assertSee('Salud › Dolor')->assertSee('Salud › Fiebre');
        $this->get(route('products.edit', $product))->assertOk()->assertSee('data-selected="'.json_encode($data['subcategory_ids']).'"', false);
        $this->getJson(route('datatables.products', ['draw' => 1, 'length' => 10]))
            ->assertOk()->assertJsonPath('data.0.category_name', 'Dolor · Fiebre')
            ->assertJsonPath('data.0.category_display', 'Salud')->assertJsonPath('data.0.subcategory_display', 'Dolor · Fiebre');
        $this->get(route('products.index'))->assertOk()->assertSee('<th>Subcategoría</th>', false)
            ->assertDontSee('<th>Composición</th>', false)->assertDontSee('<th>LINAME</th>', false)
            ->assertDontSee('<th>Marca</th>', false)->assertDontSee('<th>Laboratorio</th>', false);
        foreach (['category_display' => 'Salud', 'subcategory_display' => 'Fiebre'] as $field => $term) {
            $this->getJson(route('datatables.products', ['columns' => [['data' => $field, 'name' => $field, 'searchable' => 'true', 'orderable' => 'true']],
                'search' => ['value' => $term], 'order' => [['column' => 0, 'dir' => 'asc']]]))->assertOk()->assertJsonMissingPath('error')->assertJsonPath('recordsFiltered', 1);
        }
        $groups = $this->get(route('pos.index'))->assertOk()->viewData('quickSaleCategories');
        $this->assertEqualsCanonicalizing([$one->id, $two->id], $groups->modelKeys());
        foreach ($groups as $group) {
            $this->assertTrue($group->products->sole()->is($product));
        }
        $this->delete(route('categories.destroy', $two))->assertUnprocessable();
        $this->putJson(route('categories.update', $two), ['name' => $two->name, 'parent_id' => $other->id])->assertJsonValidationErrors('parent_id');

        $branch = Branch::factory()->for($user->company)->create();
        $warehouse = Warehouse::factory()->for($branch)->create();
        InventoryMovement::create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'type' => InventoryMovementType::InitialStock, 'quantity' => 17, 'user_id' => $user->id]);
        foreach ([$one, $two] as $category) {
            foreach (['stock', 'kardex'] as $table) {
                $result = $this->getJson(route('datatables.'.$table, ['category_id' => $category->id, 'draw' => 1, 'length' => 10]))
                    ->assertOk()->assertJsonMissingPath('error')->assertJsonPath('recordsFiltered', 1)
                    ->assertJsonPath('data.0.category_name', 'Dolor · Fiebre');
                if ($table === 'kardex') {
                    $this->assertSame('17 u', strip_tags($result->json('data.0.balance')));
                }
            }
        }
        $this->put(route('products.update', $product), ['subcategory_ids' => [$two->id]] + $data)->assertSessionHasNoErrors();
        $this->assertSame([$two->id], $product->refresh()->subcategoryIds());
        $this->put(route('products.update', $product), ['subcategory_ids' => null] + $data)->assertSessionHasNoErrors();
        $this->assertSame($root->id, $product->refresh()->category_id);
        $this->assertSame([], $product->subcategoryIds());
        $this->getJson(route('datatables.products'))->assertOk()->assertJsonPath('data.0.category_display', 'Salud')
            ->assertJsonPath('data.0.subcategory_display', null);
    }
}
