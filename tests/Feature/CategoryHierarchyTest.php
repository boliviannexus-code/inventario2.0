<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CategoryHierarchyTest extends TestCase
{
    use RefreshDatabase;

    public function test_pharmacy_catalog_preserves_existing_categories_and_hierarchy(): void
    {
        $company = Company::factory()->create();
        $existing = Category::factory()->for($company)->create(['name' => 'Medicamentos', 'active' => false]);
        $this->seed(CategorySeeder::class);
        $this->seed(CategorySeeder::class);
        $categories = Category::whereCompanyId($company->id)->get()->keyBy('name');
        $this->assertCount(410, $categories);
        $this->assertSame($existing->id, $categories['Medicamentos']->id);
        $this->assertFalse($categories['Medicamentos']->active);
        foreach (['Higiene bucal', 'Higiene corporal', 'Cuidado capilar'] as $child) {
            $this->assertSame($categories['Cuidado personal']->id, $categories[$child]->parent_id);
        }
    }

    public function test_web_and_api_validate_parent_and_prevent_cycles(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            $user->givePermissionTo(Permission::findOrCreate("categories.$action"));
        }
        $this->actingAs($user);
        $root = Category::factory()->for($user->company)->create();
        $other = Category::factory()->create();
        $this->get(route('categories.create'))->assertOk()->assertSee($root->name)->assertDontSee($other->name);
        $this->postJson(route('categories.store'), ['name' => 'Ajena', 'parent_id' => $other->id])->assertJsonValidationErrors('parent_id');
        $this->postJson(route('api.v1.categories.store'), ['name' => 'Hija', 'parent_id' => $root->id, 'active' => false])
            ->assertCreated()->assertJsonPath('data.parent_id', $root->id)->assertJsonPath('data.active', false);
        $child = Category::whereName('Hija')->sole();
        $leaf = Category::factory()->for($user->company)->create(['parent_id' => $child->id]);
        $this->get(route('categories.edit', $root))->assertOk()->assertDontSee($leaf->name);
        $this->get(route('categories.index'))->assertOk()->assertSee('Categorías principales');
        $this->getJson(route('datatables.categories'))->assertJsonMissingPath('error')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $root->id)
            ->assertJsonPath('data.0.children_count', 1);
        $this->get(route('categories.index', ['parent_id' => $root->id]))->assertOk()->assertSee('Subcategorías de '.$root->name);
        $this->getJson(route('datatables.categories', ['parent_id' => $root->id]))
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $child->id)
            ->assertJsonPath('data.0.subcategories', fn ($html) => str_contains($html, 'Subcategorías (1)'));
        $this->getJson(route('datatables.categories', ['parent_id' => $child->id]))
            ->assertJsonPath('data.0.id', $leaf->id)->assertJsonPath('data.0.subcategories', '');
        $this->getJson(route('datatables.categories', ['parent_id' => $leaf->id]))->assertJsonCount(0, 'data');
        $this->getJson(route('datatables.categories', ['parent_id' => $other->id]))->assertNotFound();
        $this->get(route('categories.create', ['parent_id' => $root->id]))->assertOk()
            ->assertSee('value="'.$root->id.'" selected', false);
        foreach ([$root, $leaf] as $invalid) {
            $this->putJson(route('categories.update', $root), ['name' => $root->name, 'parent_id' => $invalid->id])->assertJsonValidationErrors('parent_id');
        }
        $this->deleteJson(route('categories.destroy', $root))->assertUnprocessable();
        $this->putJson(route('api.v1.categories.update', $child), ['name' => 'Hija', 'parent_id' => null, 'is_active' => true])
            ->assertOk()->assertJsonPath('data.active', true);
        $this->assertNull($child->refresh()->parent_id);
    }
}
