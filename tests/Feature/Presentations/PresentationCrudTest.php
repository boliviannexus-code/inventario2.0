<?php

namespace Tests\Feature\Presentations;

use App\Models\Company;
use App\Models\MeasurementUnit;
use App\Models\Presentation;
use App\Models\User;
use App\Services\CompanyService;
use Database\Seeders\PresentationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PresentationCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_company_sees_its_own_default_presentations(): void
    {
        Presentation::create(['name' => 'Unidad', 'units_per_package' => 1]);
        $company = app(CompanyService::class)->create(['name' => 'Farmacia']);
        $user = User::factory()->for($company)->create();
        $user->givePermissionTo(Permission::findOrCreate('product-presentations.view'));

        $this->actingAs($user)->getJson(route('datatables.product-presentations'))
            ->assertOk()->assertJsonMissingPath('error')->assertJsonCount(15, 'data')
            ->assertJsonPath('recordsTotal', 15);
        $this->assertEquals([
            'Caja x 30' => 30, 'Caja x 100' => 100, 'Blíster x 5' => 5, 'Blíster x 10' => 10, 'Blíster x 20' => 20,
            'Frasco' => 1, 'Frasco gotero' => 1, 'Ampolla' => 1, 'Vial' => 1, 'Tubo' => 1,
            'Unidad' => 1, 'Caja x 10' => 10, 'Caja x 20' => 20, 'Paquete x 6' => 6, 'Paquete x 12' => 12,
        ], Presentation::whereCompanyId($company->id)->whereIsActive(true)->pluck('units_per_package', 'name')->all());
    }

    public function test_upgrade_and_reseeding_only_initialize_empty_companies(): void
    {
        [$empty, $custom, $deleted] = Company::factory()->count(3)->create();
        Presentation::create(['company_id' => $custom->id, 'name' => 'Frasco', 'units_per_package' => 3, 'is_active' => false]);
        Presentation::create(['company_id' => $deleted->id, 'name' => 'Unidad', 'units_per_package' => 1])->delete();

        $migration = require database_path('migrations/2026_12_21_000008_initialize_company_presentations.php');
        $migration->up();
        $this->assertSame(5, Presentation::whereCompanyId($empty->id)->count());
        $this->seed(PresentationSeeder::class);
        $this->assertSame(5, Presentation::whereCompanyId($empty->id)->count());
        $this->assertFalse(Presentation::whereCompanyId($custom->id)->sole()->is_active);
        $this->assertFalse(Presentation::whereCompanyId($deleted->id)->exists());
        $this->assertDatabaseCount('presentations', 7);
        $this->assertDatabaseCount('product_presentations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_user_can_manage_presentations(): void
    {
        $user = User::factory()->for(Company::factory())->create();
        $permissions = [
            'product-presentations.view',
            'product-presentations.create',
            'product-presentations.update',
            'product-presentations.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $user->givePermissionTo($permissions);
        $unit = MeasurementUnit::factory()->for($user->company)->create();
        $wrongUnit = MeasurementUnit::factory()->for(Company::factory())->create();
        $this->actingAs($user)->postJson(route('product-presentations.store'), [
            'name' => 'Caja externa', 'units_per_package' => 24, 'measurement_unit_id' => $wrongUnit->id,
        ])->assertJsonValidationErrors('measurement_unit_id');

        $this
            ->actingAs($user)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson(route('product-presentations.store'), [
                'name' => 'Caja x 30',
                'measurement_unit_id' => $unit->id,
                'units_per_package' => 30,
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $presentation = Presentation::query()->where('name', 'Caja x 30')->firstOrFail();

        $this
            ->actingAs($user)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->putJson(route('product-presentations.update', $presentation), [
                'name' => 'Caja x 30 actualizada',
                'measurement_unit_id' => $unit->id,
                'units_per_package' => 30,
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('presentations', [
            'id' => $presentation->id,
            'name' => 'Caja x 30 actualizada',
            'is_active' => false,
        ]);
    }
}
