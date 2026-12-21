<?php

namespace Tests\Feature\MeasurementUnits;

use App\Models\Company;
use App\Models\MeasurementUnit;
use App\Models\User;
use Database\Seeders\MeasurementUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MeasurementUnitSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_units_upgrade_in_place_and_are_scoped_to_each_company(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $unit = MeasurementUnit::factory()->for($company)->create(['name' => 'Unidad', 'abbreviation' => 'un', 'is_active' => false]);
        $this->seed(MeasurementUnitSeeder::class);
        $this->seed(MeasurementUnitSeeder::class);
        $this->assertSame('und', $unit->refresh()->abbreviation);
        $this->assertFalse($unit->is_active);
        foreach ([$company->id, $other->id, null] as $id) {
            $units = MeasurementUnit::where('company_id', $id)->pluck('type', 'abbreviation');
            $this->assertCount(18, $units);
            $this->assertSame('Cantidad', $units['vial']);
            $this->assertSame('Empaque', $units['got']);
            $this->assertSame('Volumen', $units['L']);
            $this->assertSame('Actividad biológica', $units['UI']);
            $this->assertSame('Proporción', $units['%']);
            $this->assertSame('Empaque', $units['cj']);
            $this->assertSame('Masa', $units['mcg']);
        }

        $user = User::factory()->for($company)->create();
        foreach (['view', 'create', 'update'] as $action) {
            $user->givePermissionTo(Permission::findOrCreate("measurement-units.$action"));
        }
        $this->actingAs($user)->get(route('measurement-units.create'))->assertOk()->assertSee('Actividad biológica');
        $this->getJson(route('datatables.measurement-units'))->assertJsonPath('recordsTotal', 18)->assertJsonMissingPath('error');
        $data = ['name' => 'Sobre', 'abbreviation' => 'sob'];
        $this->postJson(route('measurement-units.store'), $data + ['type' => 'Incorrecto'])->assertJsonValidationErrors('type');
        $this->post(route('measurement-units.store'), $data + ['type' => 'Empaque'])->assertSessionHasNoErrors();
        $envelope = MeasurementUnit::whereName('Sobre')->sole();
        $this->get(route('measurement-units.show', $envelope))->assertOk()->assertSee('Empaque');
        $this->put(route('measurement-units.update', $envelope), $data + ['type' => 'Cantidad'])->assertSessionHasNoErrors();
        $this->assertSame('Cantidad', $envelope->refresh()->type);
    }
}
