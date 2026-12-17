<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class WarehouseLocationTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warehouse = Warehouse::factory()->create();
        $this->user = User::factory()->create(['company_id' => $this->warehouse->company_id]);
        $this->user->givePermissionTo(Permission::findOrCreate('inventory.view'));
        $this->actingAs($this->user);
    }

    public function test_only_available_warehouses_are_visible_and_accessible(): void
    {
        $this->user->givePermissionTo(Permission::findOrCreate('inventory.movements'));
        $unavailable = [
            Warehouse::factory()->create(),
            Warehouse::factory()->for($this->warehouse->branch)->create(['is_active' => false]),
            Warehouse::factory()->for(Branch::factory()->create([
                'company_id' => $this->user->company_id, 'is_active' => false,
            ]))->create(),
        ];

        $page = $this->get(route('inventory.locations.index'))->assertOk()
            ->assertSee('Ver ubicaciones')->assertSee(route('inventory.locations.show', $this->warehouse));

        foreach ($unavailable as $warehouse) {
            $page->assertDontSee(route('inventory.locations.show', $warehouse).'"', false);
            $this->get(route('inventory.locations.show', $warehouse))->assertNotFound();
            $this->post(route('inventory.locations.store', $warehouse), ['name' => 'A', 'levels' => 1])->assertNotFound();
        }
        $this->assertDatabaseCount('warehouse_locations', 0);
    }

    public function test_viewer_cannot_create_locations(): void
    {
        $this->get(route('inventory.locations.show', $this->warehouse))
            ->assertOk()->assertDontSee('Nueva ubicación');
        $this->post(route('inventory.locations.store', $this->warehouse), ['name' => 'A', 'levels' => 1])
            ->assertForbidden();
    }

    public function test_locations_are_created_and_validated_per_warehouse(): void
    {
        $this->user->givePermissionTo(Permission::findOrCreate('inventory.movements'));
        $url = route('inventory.locations.show', $this->warehouse);
        $this->get($url)->assertOk()->assertSee('Nueva ubicación');
        $data = ['name' => 'Rack B-17', 'levels' => 4, 'detail' => 'Pasillo norte'];
        $this->post($url, $data)->assertRedirect($url);
        $this->assertDatabaseHas('warehouse_locations', $data + ['warehouse_id' => $this->warehouse->id]);
        $this->get($url)->assertOk()->assertSee('Rack B-17')->assertSee('Pasillo norte');
        $this->post($url, ['name' => ' rack b-17 ', 'levels' => 1])->assertSessionHasErrors('name');
        foreach ([0, -1, 1.5] as $levels) {
            $this->post($url, ['name' => '', 'levels' => $levels])->assertSessionHasErrors(['name', 'levels']);
        }

        $other = Warehouse::factory()->for($this->warehouse->branch)->create();
        $otherUrl = route('inventory.locations.show', $other);
        $this->get($otherUrl)->assertOk()->assertDontSee('Rack B-17');
        $this->post($otherUrl, ['name' => 'Rack B-17', 'levels' => 2])->assertRedirect($otherUrl);
        $this->assertDatabaseCount('warehouse_locations', 2);
    }

    public function test_editing_preserves_detail_and_rejects_duplicate_names_in_the_warehouse(): void
    {
        $this->user->givePermissionTo(Permission::findOrCreate('inventory.movements'));
        $location = $this->warehouse->locations()->create(['name' => 'A', 'levels' => 2, 'detail' => 'Norte']);
        $this->warehouse->locations()->create(['name' => 'B', 'levels' => 3]);
        $edit = route('inventory.locations.edit', [$this->warehouse, $location]);
        $update = route('inventory.locations.update', [$this->warehouse, $location]);
        $show = route('inventory.locations.show', $this->warehouse);
        $this->get($show)->assertOk()->assertSee($edit);
        $this->get($edit)->assertOk()->assertSee('value="A"', false)->assertSee('value="2"', false);
        $this->put($update, ['name' => 'A', 'levels' => 4])->assertRedirect($show);
        $this->assertSame(4, $location->refresh()->levels);
        $this->from($edit)->put($update, ['name' => ' b ', 'levels' => 5])
            ->assertRedirect($edit)->assertSessionHasErrors('name');
        $this->assertSame('A', $location->refresh()->name);
        $this->put($update, ['name' => 'C', 'levels' => 0])->assertSessionHasErrors('levels');
        $this->put($update, ['name' => 'C', 'levels' => 6, 'detail' => 'Sur'])->assertRedirect($show);
        $this->assertDatabaseHas('warehouse_locations', [
            'id' => $location->id, 'name' => 'C', 'levels' => 6, 'detail' => 'Norte',
        ]);
    }

    public function test_editing_requires_permission_and_a_location_in_the_selected_warehouse(): void
    {
        $location = $this->warehouse->locations()->create(['name' => 'A', 'levels' => 1]);
        $data = ['name' => 'B', 'levels' => 2];
        $this->get(route('inventory.locations.edit', [$this->warehouse, $location]))->assertForbidden();
        $this->put(route('inventory.locations.update', [$this->warehouse, $location]), $data)->assertForbidden();

        $this->user->givePermissionTo(Permission::findOrCreate('inventory.movements'));
        $other = Warehouse::factory()->for($this->warehouse->branch)->create();
        $foreign = Warehouse::factory()->create();
        $foreignLocation = $foreign->locations()->create(['name' => 'X', 'levels' => 3]);
        foreach ([[$other, $location], [$foreign, $foreignLocation]] as $params) {
            $this->get(route('inventory.locations.edit', $params))->assertNotFound();
            $this->put(route('inventory.locations.update', $params), $data)->assertNotFound();
        }
    }
}
