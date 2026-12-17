<?php

namespace Tests\Feature\Products;

use App\Models\Category;
use App\Models\Company;
use App\Models\Concentration;
use App\Models\MeasurementUnit;
use App\Models\PharmaceuticalForm;
use App\Models\Product;
use App\Models\User;
use App\Services\LinameCatalog;
use Database\Seeders\ConcentrationSeeder;
use Database\Seeders\PharmaceuticalFormSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MedicineCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_management_and_seeding(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        $this->actingAs($user)->get(route('concentrations.index'))->assertForbidden();
        $this->seed([PharmaceuticalFormSeeder::class, ConcentrationSeeder::class]);
        $this->assertCount(782, app(LinameCatalog::class)->options(null)['medicines']);
        foreach (['pharmaceutical-forms' => [PharmaceuticalForm::class, 72], 'concentrations' => [Concentration::class, 292]] as $slug => [$model,$count]) {
            foreach (['view', 'create', 'update', 'delete'] as $action) {
                $user->givePermissionTo(Permission::findOrCreate("$slug.$action"));
            }
            $this->get(route("$slug.index"))->assertOk();
            $this->get(route("$slug.create"))->assertOk();
            $this->getJson(route("datatables.$slug", ['draw' => 1, 'start' => 0, 'length' => 10]))->assertOk()
                ->assertJsonPath('recordsTotal', $count)
                ->assertJsonMissingPath('error')
                ->assertJsonCount(10, 'data')
                ->assertJsonStructure(['data' => [['id', 'name', 'actions']]]);
            $this->post(route("$slug.store"), ['name' => 'Prueba'])->assertRedirect();
            $entry = $model::whereName('Prueba')->sole();
            $this->get(route("$slug.show", $entry))->assertOk();
            $this->put(route("$slug.update", $entry), ['name' => 'Otra', 'is_active' => 0])->assertRedirect();
            $this->assertFalse($entry->refresh()->is_active);
            $this->delete(route("$slug.destroy", $entry))->assertRedirect();
            $this->assertSoftDeleted($entry);
        }
    }

    public function test_existing_pharmaceutical_details_stay_separate_from_general_products(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        foreach (['products.view', 'products.create', 'products.update', 'concentrations.delete'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }
        $this->actingAs($user)->get(route('products.create'))->assertOk()->assertDontSee('Abacavir');
        $form = PharmaceuticalForm::whereName('Comprimido')->sole();
        $strength = Concentration::whereName('300 mg')->sole();
        $product = Product::factory()->recycle($user->company)->withLegacyDetails([
            'pharmaceutical_form_id' => $form->id, 'concentration_id' => $strength->id,
        ])->create(['name' => 'Abacavir']);
        $this->assertSame('Abacavir · Comprimido · 300 mg', $product->display_name);
        $this->getJson(route('api.v1.products.show', $product))->assertOk()
            ->assertJsonMissingPath('data.pharmaceutical_form_id')
            ->assertJsonMissingPath('data.concentration_id');
        $this->deleteJson(route('concentrations.destroy', $strength))->assertUnprocessable();
        $this->get(route('products.edit', $product))->assertOk()->assertDontSee('name="concentration_id"', false);
        $this->put(route('products.update',$product), ['name'=>'Modificado', 'category_id'=>$product->category_id])->assertSessionHasNoErrors();
        $this->assertSame($strength->id, $product->refresh()->legacyDetail->concentration_id);
    }
}
