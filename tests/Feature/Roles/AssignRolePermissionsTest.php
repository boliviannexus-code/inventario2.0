<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AssignRolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_and_permission_labels_are_displayed_in_spanish_without_changing_values(): void
    {
        $actor = User::factory()->create();
        Permission::findOrCreate('roles.assign-permissions');
        Permission::findOrCreate('categories.view');
        $actor->givePermissionTo('roles.assign-permissions');

        $role = Role::findOrCreate('manager');
        $role->givePermissionTo('categories.view');

        $response = $this
            ->actingAs($actor)
            ->get(route('roles.permissions.form', $role));

        $response->assertOk();
        $response->assertSee('Gerente');
        $response->assertSee('Mapa de acceso')->assertSee('Activar visibles')->assertSee('Buscar permisos');
        $response->assertSee('Laboratorios')->assertSee('Distribuidores')->assertSee('gestión de precios');
        $response->assertSee('Categorías');
        $response->assertSee('Categorías: Ver');
        $response->assertSee('value="categories.view"', false);
    }

    public function test_role_permissions_can_be_saved_without_role_name(): void
    {
        $actor = User::factory()->create();
        Permission::findOrCreate('roles.assign-permissions');
        $actor->givePermissionTo('roles.assign-permissions');

        $role = Role::findOrCreate('manager');
        Permission::findOrCreate('categories.view');

        $response = $this
            ->actingAs($actor)
            ->patch(route('roles.permissions', $role), [
                'permissions' => ['categories.view'],
            ]);

        $response->assertRedirect(route('roles.index'));
        $this->assertTrue($role->fresh()->hasPermissionTo('categories.view'));
    }

    public function test_all_category_permissions_can_be_removed_from_super_admin(): void
    {
        $actor = User::factory()->create();
        $requiredPermissions = [
            'roles.assign-permissions',
            'roles.view',
            'roles.edit',
        ];
        $categoryPermissions = [
            'categories.view',
            'categories.create',
            'categories.edit',
            'categories.update',
            'categories.delete',
        ];

        foreach ([...$requiredPermissions, ...$categoryPermissions] as $permission) {
            Permission::findOrCreate($permission);
        }

        $actor->givePermissionTo('roles.assign-permissions');

        $role = Role::findOrCreate('super_admin');
        $role->syncPermissions([...$requiredPermissions, ...$categoryPermissions]);

        $response = $this
            ->actingAs($actor)
            ->patch(route('roles.permissions', $role), [
                'permissions' => $requiredPermissions,
            ]);

        $response->assertRedirect(route('roles.index'));

        $role->refresh();
        $this->assertTrue($role->hasAllPermissions($requiredPermissions));
        $this->assertFalse($role->hasAnyPermission($categoryPermissions));
    }

    public function test_permissions_form_offers_copying_configuration_from_another_role(): void
    {
        $actor = User::factory()->create();
        Permission::findOrCreate('roles.assign-permissions');
        Permission::findOrCreate('companies.view');
        $actor->givePermissionTo('roles.assign-permissions');
        $source = Role::findOrCreate('manager');
        $source->givePermissionTo('companies.view');
        $target = Role::findOrCreate('viewer');

        $response = $this->actingAs($actor)->get(route('roles.permissions.form', $target));

        $response->assertOk();
        $response->assertSee('Copiar permisos de otro rol');
        $response->assertSee('Copiar configuración');
        $response->assertSee('Gerente (1 permiso)');
        $response->assertSee('data-permissions=', false);
        $response->assertDontSee('Visualizador (', false);
    }

    public function test_registration_restores_missing_permissions_and_preserves_configured_access(): void
    {
        $role = Role::findOrCreate('configured-role', 'web');
        $custom = Permission::findOrCreate('custom.view', 'web');
        $role->givePermissionTo($custom);
        Permission::where('name', 'reports.view')->delete();
        PermissionCatalog::register();
        PermissionCatalog::register();
        $this->assertTrue(Permission::where('name', 'reports.view')->exists());
        $this->assertSame(['custom.view'], $role->fresh()->permissions->pluck('name')->all());
        $this->assertSame(count(PermissionCatalog::NAMES), Permission::whereIn('name', PermissionCatalog::NAMES)->count());
    }

    public function test_system_permissions_cannot_be_renamed_or_deleted_but_custom_permissions_can(): void
    {
        PermissionCatalog::register();
        $actor = User::factory()->create();
        $actor->givePermissionTo(['permissions.edit', 'permissions.delete']);
        $system = Permission::findByName('products.view', 'web');
        $this->actingAs($actor)->putJson(route('permissions.update', $system), ['name' => 'renamed.view'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->deleteJson(route('permissions.destroy', $system), [], ['X-Requested-With' => 'XMLHttpRequest'])->assertUnprocessable();
        $this->assertSame('products.view', $system->fresh()->name);
        $custom = Permission::findOrCreate('custom.view', 'web');
        $this->put(route('permissions.update', $custom), ['name' => 'custom.edit'])->assertRedirect();
        $this->delete(route('permissions.destroy', $custom))->assertRedirect();
        $this->assertDatabaseMissing('permissions', ['id' => $custom->id]);
    }

    public function test_unchecking_every_permission_in_the_role_edit_form_clears_access(): void
    {
        PermissionCatalog::register();
        $actor = User::factory()->create();
        $actor->givePermissionTo(['roles.edit', 'roles.assign-permissions']);
        $role = Role::findOrCreate('configured-role', 'web');
        $role->givePermissionTo('products.view');
        $this->actingAs($actor)->put(route('roles.update', $role), ['name' => $role->name, 'permissions_submitted' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertCount(0, $role->fresh()->permissions);
        $role->givePermissionTo('products.view');
        $this->put(route('roles.update', $role), ['name' => $role->name])->assertRedirect();
        $this->assertTrue($role->fresh()->hasPermissionTo('products.view'));
    }

    public function test_creating_or_editing_a_role_cannot_bypass_the_assign_permissions_access(): void
    {
        PermissionCatalog::register();
        $actor = User::factory()->create();
        $actor->givePermissionTo(['roles.create', 'roles.edit']);
        $role = Role::findOrCreate('target-role', 'web');
        $this->actingAs($actor)->post(route('roles.store'), ['name' => 'unauthorized-role', 'permissions' => ['roles.assign-permissions']])
            ->assertForbidden();
        $this->put(route('roles.update', $role), ['name' => $role->name, 'permissions' => ['roles.assign-permissions']])
            ->assertForbidden();
        $this->get(route('roles.edit', $role))->assertOk()->assertDontSee('data-permission-matrix', false);
        $this->put(route('roles.update', $role), ['name' => 'renamed-role'])->assertRedirect();
        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_lists_filter_spanish_role_and_menu_labels_and_enforce_access(): void
    {
        $actor = User::factory()->create();
        $role = Role::findOrCreate('manager');
        $role->givePermissionTo('products.view');
        $this->actingAs($actor)->getJson(route('datatables.roles'))->assertForbidden();
        $this->getJson(route('datatables.permissions'))->assertForbidden();
        $actor->givePermissionTo(['roles.view', 'permissions.view', 'roles.assign-permissions']);
        $this->get(route('permissions.index'))->assertOk();
        $this->get(route('permissions.create'))->assertForbidden();
        $this->get(route('roles.index'))->assertOk()->assertSee('roles-columns');
        $query = [
            'columns' => [['data' => 'name', 'name' => 'name', 'searchable' => 'true']],
            'search' => ['value' => 'Gerente'],
        ];
        $this->getJson(route('datatables.roles', $query))->assertOk()->assertJsonMissingPath('error')
            ->assertJsonPath('data.0.name', 'Gerente')->assertJsonPath('data.0.permissions_count', 1)
            ->assertSee('Configurar acceso');
        $query['search']['value'] = 'Distribuidores';
        $this->getJson(route('datatables.permissions', $query))->assertOk()->assertJsonMissingPath('error')
            ->assertJsonPath('recordsFiltered', 4);
    }
}
