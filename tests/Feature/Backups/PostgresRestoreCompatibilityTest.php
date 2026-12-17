<?php

declare(strict_types=1);

namespace Tests\Feature\Backups;

use App\Services\Backup\PostgresDatabaseBackupManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Tests\TestCase;

final class PostgresRestoreCompatibilityTest extends TestCase
{
    public function test_restore_replaces_newer_local_relations_and_rolls_back_invalid_sql(): void
    {
        $database = 'backup_compatibility_'.bin2hex(random_bytes(6));
        $admin = DB::connection()->getPdo();
        $admin->exec('CREATE DATABASE "'.$database.'"');
        $db = DB::connection()->getConfig();
        $connection = null;

        try {
            $connection = new PDO("pgsql:host={$db['host']};port={$db['port']};dbname={$database}", $db['username'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            config(['database.connections.pgsql' => array_replace($db, ['url' => null]), 'database.connections.pgsql.database' => $database, 'backups.disk' => 'restore-compatibility']);
            Storage::fake('restore-compatibility');
            $manager = new PostgresDatabaseBackupManager;
            foreach (config('backups.required_tables') as $table) {
                $connection->exec('CREATE TABLE "'.$table.'" (id integer PRIMARY KEY)');
            }
            $connection->exec('INSERT INTO migrations VALUES (1); CREATE TABLE stock_groups (id integer PRIMARY KEY); INSERT INTO stock_groups VALUES (1); CREATE TABLE stock_records (id integer PRIMARY KEY);');
            $backup = $manager->create();
            $connection->exec('ALTER TABLE stock_records ADD COLUMN stock_group_id integer REFERENCES stock_groups(id); CREATE TABLE local_only (id integer);');

            $uploaded = $manager->import(UploadedFile::fake()->createWithContent('inventario.sql.gz', file_get_contents($manager->absolutePath($backup['name']))));
            $safety = $manager->create();
            $manager->restoreSafely($uploaded['name'], $safety['name']);

            $this->assertNull($connection->query("SELECT to_regclass('public.local_only')")->fetchColumn() ?: null);
            $this->assertSame(0, (int) $connection->query("SELECT count(*) FROM information_schema.columns WHERE table_name = 'stock_records' AND column_name = 'stock_group_id'")->fetchColumn());
            $this->assertSame(1, (int) $connection->query('SELECT count(*) FROM stock_groups')->fetchColumn());

            $connection->exec('DROP TABLE sales;');
            $incomplete = $manager->create();
            $connection->exec('CREATE TABLE sales (id integer PRIMARY KEY); INSERT INTO sales VALUES (45);');
            try {
                $manager->restore($incomplete['name']);
                $this->fail('Incomplete schema should fail before commit.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('tablas requeridas', $exception->getMessage());
            }
            $this->assertSame(45, (int) $connection->query('SELECT id FROM sales')->fetchColumn());

            $original = $manager->absolutePath($backup['name']);
            file_put_contents($original, gzencode(gzdecode(file_get_contents($original))."\nSELECT 1;"));
            try {
                $manager->restore($backup['name']);
                $this->fail('Altered SQL should fail.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('firma', $exception->getMessage());
            }
            $this->assertSame(45, (int) $connection->query('SELECT id FROM sales')->fetchColumn());
        } finally {
            $connection = null;
            $admin->exec('DROP DATABASE "'.$database.'" WITH (FORCE)');
            Storage::disk('restore-compatibility')->deleteDirectory('');
        }
    }
}
