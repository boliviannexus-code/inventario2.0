<?php

declare(strict_types=1);

namespace Tests\Feature\Backups;

use App\Contracts\DatabaseBackupManager;
use App\Exceptions\DatabaseRestoreException;
use App\Models\Company;
use App\Models\User;
use App\Services\Backup\PostgresDatabaseBackupManager;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class DatabaseBackupModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_list_and_create_backups(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.view', 'backups.create']);

        $this->actingAs($user)->get(route('backups.index'))
            ->assertOk()
            ->assertSee('Respaldos de base de datos')
            ->assertSee(FakeDatabaseBackupManager::FILE);

        $this->actingAs($user)->post(route('backups.store'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, $fake->createCalls);
    }

    public function test_user_without_permission_cannot_access_backups(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('backups.index'))
            ->assertForbidden();
    }

    public function test_restore_requires_checked_confirmation_and_creates_safety_backup(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.restore']);
        $route = route('backups.restore', FakeDatabaseBackupManager::FILE);

        $this->actingAs($user)->post($route, ['confirmation' => '0'])
            ->assertSessionHasErrors('confirmation');
        $this->assertSame(0, $fake->createCalls);

        $this->actingAs($user)->post($route, ['confirmation' => '1'])
            ->assertRedirect(route('backups.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, $fake->createCalls);
        $this->assertSame([[FakeDatabaseBackupManager::FILE, FakeDatabaseBackupManager::FILE]], $fake->safeRestores);
    }

    public function test_uploaded_backup_is_imported_and_restored_after_safety_backup(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.restore']);
        $file = UploadedFile::fake()->createWithContent(
            'respaldo-descargado.sql.gz',
            gzencode("-- PostgreSQL database dump\n") ?: '',
        );

        $this->actingAs($user)->post(route('backups.upload-restore'), [
            'backup_file' => $file,
            'confirmation' => '1',
        ])->assertRedirect(route('backups.index'))->assertSessionHas('success');

        $this->assertSame(1, $fake->createCalls);
        $this->assertSame(['respaldo-descargado.sql.gz'], $fake->imported);
        $this->assertSame([[FakeDatabaseBackupManager::FILE, FakeDatabaseBackupManager::FILE]], $fake->safeRestores);
    }

    public function test_uploaded_restore_rejects_wrong_extension_and_confirmation(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.restore']);

        $this->actingAs($user)->post(route('backups.upload-restore'), [
            'backup_file' => UploadedFile::fake()->createWithContent('respaldo.zip', 'invalid'),
            'confirmation' => '0',
        ])->assertSessionHasErrors(['backup_file', 'confirmation']);

        $this->assertSame(0, $fake->createCalls);
        $this->assertSame([], $fake->imported);
        $this->assertSame([], $fake->safeRestores);
    }

    public function test_restore_reports_when_previous_state_was_recovered(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $fake->restoreFailure = new DatabaseRestoreException('Falló y se recuperó.', true);
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.restore']);

        $this->actingAs($user)->post(route('backups.restore', FakeDatabaseBackupManager::FILE), [
            'confirmation' => '1',
        ])->assertSessionHas('error', 'La restauración tuvo un error. El estado anterior fue recuperado automáticamente.');

        $this->assertSame(1, $fake->createCalls);
        $this->assertSame([[FakeDatabaseBackupManager::FILE, FakeDatabaseBackupManager::FILE]], $fake->safeRestores);
    }

    public function test_backup_deletion_requires_checked_confirmation_and_permission(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $route = route('backups.destroy', FakeDatabaseBackupManager::FILE);
        $authorized = $this->userWithPermissions(['backups.delete']);

        $this->actingAs($authorized)->delete($route, ['confirmation' => '0'])
            ->assertSessionHasErrors('confirmation');
        $this->assertSame([], $fake->deleted);

        $this->actingAs($authorized)->delete($route, ['confirmation' => '1'])
            ->assertRedirect(route('backups.index'))
            ->assertSessionHas('success');
        $this->assertSame([FakeDatabaseBackupManager::FILE], $fake->deleted);

        $this->actingAs(User::factory()->create())->delete($route, ['confirmation' => '1'])
            ->assertForbidden();
    }

    public function test_selected_backups_are_deleted_with_permission_and_confirmation(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.view', 'backups.delete']);
        $names = [FakeDatabaseBackupManager::FILE, 'inventario-20260818-130000-a1b2c3.sql.gz'];
        $route = route('backups.destroy-selected');

        $this->actingAs($user)->get(route('backups.index'))->assertOk()->assertSee('Eliminar seleccionados');
        $this->actingAs($user)->delete($route, ['backups' => $names, 'confirmation' => '0'])
            ->assertSessionHasErrors('confirmation');
        $this->actingAs($user)->delete($route, ['backups' => [], 'confirmation' => '1'])
            ->assertSessionHasErrors('backups');
        $this->actingAs($user)->delete($route, ['backups' => [FakeDatabaseBackupManager::FILE, '../secret'], 'confirmation' => '1'])
            ->assertSessionHasErrors('backups.1');
        $this->actingAs($user)->delete($route, ['backups' => [FakeDatabaseBackupManager::FILE, FakeDatabaseBackupManager::FILE], 'confirmation' => '1'])
            ->assertSessionHasErrors('backups.0');
        $this->assertSame([], $fake->deleted);

        $this->actingAs($user)->delete($route, ['backups' => $names, 'confirmation' => '1'])
            ->assertRedirect(route('backups.index'))->assertSessionHas('success');
        $this->assertSame($names, $fake->deleted);

        $this->actingAs(User::factory()->create())->delete($route, ['backups' => $names, 'confirmation' => '1'])
            ->assertForbidden();
        $this->assertSame($names, $fake->deleted);
    }

    public function test_bulk_deletion_reports_partial_failure_and_continues(): void
    {
        $fake = new FakeDatabaseBackupManager;
        $fake->deleteFailure = FakeDatabaseBackupManager::FILE;
        $this->app->instance(DatabaseBackupManager::class, $fake);
        $user = $this->userWithPermissions(['backups.delete']);
        $other = 'inventario-20260818-130000-a1b2c3.sql.gz';

        $this->actingAs($user)->delete(route('backups.destroy-selected'), [
            'backups' => [FakeDatabaseBackupManager::FILE, $other],
            'confirmation' => '1',
        ])->assertRedirect(route('backups.index'))
            ->assertSessionHas('error', 'Se eliminaron 1 de 2 respaldos. No se pudieron eliminar los restantes.');

        $this->assertSame([$other], $fake->deleted);
    }

    public function test_only_a_system_administrator_with_the_permission_may_access_all_companies(): void
    {
        $this->app->instance(DatabaseBackupManager::class, new FakeDatabaseBackupManager);
        $company = Company::factory()->create();
        $user = $this->userWithPermissions(['backups.view']);
        $user->update(['company_id' => $company->id]);
        $this->actingAs($user)->get(route('backups.index'))->assertOk();
        $this->post(route('backups.store'))->assertForbidden();
        $ordinary = User::factory()->for($company)->create();
        $ordinary->givePermissionTo('backups.view');
        $this->actingAs($ordinary)->get(route('backups.index'))->assertForbidden();
        Company::factory()->create();
        $this->actingAs($user)->get(route('backups.index'))->assertForbidden();
    }

    public function test_unsigned_or_modified_sql_cannot_be_published(): void
    {
        Storage::fake('backup-test');
        config(['backups.disk' => 'backup-test']);
        $manager = new PostgresDatabaseBackupManager;
        foreach (["-- PostgreSQL database dump\n", '-- inventario-v1 '.str_repeat('0', 64)."\n-- PostgreSQL database dump\nSELECT 1;"] as $sql) {
            try {
                $manager->import(UploadedFile::fake()->createWithContent('falso.sql.gz', gzencode($sql)));
                $this->fail('Debe rechazarse el SQL sin firma válida.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('firma', $exception->getMessage());
            }
        }
        $this->assertEmpty(Storage::disk('backup-test')->allFiles());
    }

    public function test_postgres_restore_command_is_atomic_and_stops_on_first_error(): void
    {
        $manager = new PostgresDatabaseBackupManager;
        $method = new ReflectionMethod($manager, 'restoreCommand');
        $command = $method->invoke($manager, '/tmp/backup.sql');

        $this->assertContains('--single-transaction', $command);
        $this->assertContains('--set=ON_ERROR_STOP=1', $command);
    }

    public function test_download_returns_the_original_compressed_backup(): void
    {
        Storage::fake('backup-download-test');
        config(['backups.disk' => 'backup-download-test']);
        $manager = new PostgresDatabaseBackupManager;
        $this->app->instance(DatabaseBackupManager::class, $manager);
        $backup = $manager->create();
        $contents = file_get_contents($manager->absolutePath($backup['name']));
        $user = $this->userWithPermissions(['backups.download']);

        $response = $this->actingAs($user)->get(route('backups.download', $backup['name']))
            ->assertOk()
            ->assertDownload($backup['name'])
            ->assertHeader('Content-Type', 'application/gzip');

        $this->assertSame($contents, file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertSame(hash('sha256', $contents), $backup['checksum']);
        $this->actingAs(User::factory()->create())->get(route('backups.download', $backup['name']))->assertForbidden();
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findOrCreate('super_admin'));
        $user->givePermissionTo($permissions);

        return $user;
    }
}

final class FakeDatabaseBackupManager implements DatabaseBackupManager
{
    public const FILE = 'inventario-20260818-120000-a1b2c3.sql.gz';

    public int $createCalls = 0;

    /** @var list<string> */
    public array $imported = [];

    /** @var list<array{string, string}> */
    public array $safeRestores = [];

    public ?DatabaseRestoreException $restoreFailure = null;

    /** @var list<string> */
    public array $deleted = [];

    public ?string $deleteFailure = null;

    public function all(): Collection
    {
        return collect([$this->backup()]);
    }

    public function create(): array
    {
        $this->createCalls++;

        return $this->backup();
    }

    public function absolutePath(string $name): string
    {
        return __FILE__;
    }

    public function import(UploadedFile $file): array
    {
        $this->imported[] = $file->getClientOriginalName();

        return $this->backup();
    }

    public function restore(string $name): void
    {
        // The feature flow uses restoreSafely().
    }

    public function restoreSafely(string $name, string $safetyBackup): void
    {
        $this->safeRestores[] = [$name, $safetyBackup];

        if ($this->restoreFailure) {
            throw $this->restoreFailure;
        }
    }

    public function delete(string $name): void
    {
        if ($this->deleteFailure === $name) {
            throw new RuntimeException('No se pudo eliminar el respaldo.');
        }

        $this->deleted[] = $name;
    }

    private function backup(): array
    {
        return [
            'name' => self::FILE,
            'path' => 'backups/database/'.self::FILE,
            'size' => 1024,
            'created_at' => new DateTimeImmutable('2026-08-18 12:00:00'),
            'checksum' => str_repeat('a', 64),
        ];
    }
}
