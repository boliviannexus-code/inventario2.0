<?php

namespace Tests\Feature\Products;

use App\Models\Company;
use App\Models\ProductType;
use App\Models\User;
use Database\Seeders\ProductTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_types_and_custom_codes(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        $this->actingAs($user)->get(route('product-types.index'))->assertForbidden();
        foreach (['view','create','update','delete'] as $action) {
            $user->givePermissionTo(Permission::findOrCreate("product-types.$action"));
        }
        $this->seed(ProductTypeSeeder::class);
        $this->seed(ProductTypeSeeder::class);
        $this->get(route('product-types.index'))->assertOk()->assertSee('Código');
        $this->get(route('product-types.create'))->assertOk();
        $this->getJson(route('datatables.product-types'))->assertJsonMissingPath('error')->assertJsonCount(6, 'data');
        $types = ProductType::whereCompanyId($user->company_id)->orderBy('id')->get();
        $this->assertSame(ProductType::DEFAULTS, $types->pluck('name', 'code')->all());
        $medicine = $types->firstWhere('code', 'MEDICINE');
        $this->assertTrue($medicine->requires_batch && $medicine->requires_expiration && $medicine->tracks_inventory);
        $this->assertFalse($types->firstWhere('code', 'SERVICE')->tracks_inventory);
        $this->put(route('product-types.update', $medicine), [
            'name' => $medicine->name, 'code' => 'MEDICINE', 'requires_batch' => 0, 'requires_expiration' => 0,
        ])->assertSessionHasNoErrors();
        $this->seed(ProductTypeSeeder::class);
        $this->assertFalse($medicine->refresh()->requires_batch);
        $this->assertFalse($medicine->requires_expiration);
        $this->get(route('product-types.edit', $types[0]))->assertOk();
        $this->putJson(route('product-types.update',$types[0]),['name'=>'Nuevo','code'=>'OTHER'])->assertJsonValidationErrors('code');
        $this->deleteJson(route('product-types.destroy',$types[0]))->assertUnprocessable();
        $this->post(route('product-types.store'), ['name'=>'Equipo','code'=>'equipment'])->assertSessionHasNoErrors();
        $type = ProductType::whereCode('EQUIPMENT')->sole();
        $this->put(route('product-types.update',$type),['name'=>'Equipo nuevo','code'=>'EQUIPMENT','active'=>0, 'tracks_inventory'=>0, 'requires_batch'=>1, 'requires_expiration'=>1])->assertSessionHasNoErrors();
        $this->assertFalse($type->refresh()->active);
        $this->assertFalse($type->tracks_inventory);
        $this->assertTrue($type->requires_batch);
        $this->assertTrue($type->requires_expiration);
        $this->delete(route('product-types.destroy',$type))->assertRedirect();
        $this->assertSoftDeleted($type);
        $other = Company::factory()->create();
        $this->get(route('product-types.show', ProductType::whereCompanyId($other->id)->first()))->assertNotFound();
    }
}
