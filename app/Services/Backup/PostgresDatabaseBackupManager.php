<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Contracts\DatabaseBackupManager;
use App\Exceptions\DatabaseRestoreException;
use DateTimeImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

final class PostgresDatabaseBackupManager implements DatabaseBackupManager
{
    private FilesystemAdapter $disk;

    public function __construct()
    {
        $this->disk = Storage::disk((string) config('backups.disk'));
    }

    public function all(): Collection
    {
        return collect($this->disk->files($this->directory()))
            ->filter(fn (string $path): bool => (bool) preg_match(self::NAME, basename($path)))
            ->map(fn (string $path): array => $this->details($path))
            ->sortByDesc(fn (array $backup): int => $backup['created_at']->getTimestamp())
            ->values();
    }

    private const NAME = '/\Ainventario-\d{8}-\d{6}-[a-f0-9]{6}\.sql\.gz\z/';

    public function create(): array
    {
        $this->ensurePostgres();
        $this->ensureBinaryAvailable((string) config('backups.pg_dump_binary'), 'pg_dump');

        return $this->publish(function (string $path): void {
            $sql = tmpfile();
            if (! $sql) {
                throw new RuntimeException('No se pudo preparar el respaldo.');
            }
            try {
                $source = stream_get_meta_data($sql)['uri'];
                $process = new Process([...$this->dumpCommand(), '--file='.$source], null, $this->processEnvironment());
                $process->setTimeout((int) config('backups.timeout'));
                $process->mustRun();
                $size = fstat($sql)['size'];
                if (! $size || $size > config('backups.restore_max_bytes')) {
                    throw new RuntimeException('El tamaño del respaldo está fuera del límite de restauración.');
                }
                $signature = hash_hmac_file('sha256', $source, $this->key());
                $gzip = gzopen($path, 'wb9');
                if (! $gzip) {
                    throw new RuntimeException('No se pudo comprimir el respaldo.');
                }
                try {
                    $header = "-- inventario-v1 {$signature}\n";
                    if (gzwrite($gzip, $header) !== strlen($header) || stream_copy_to_stream($sql, $gzip) !== $size) {
                        throw new RuntimeException('No se pudo escribir el respaldo completo.');
                    }
                } finally {
                    gzclose($gzip);
                }
            } finally {
                fclose($sql);
            }
        });
    }

    public function import(UploadedFile $file): array
    {
        return $this->publish(function (string $path) use ($file): void {
            if (! copy($file->getPathname(), $path)) {
                throw new RuntimeException('No se pudo guardar el respaldo subido.');
            }
        });
    }

    private function publish(callable $write): array
    {
        $name = sprintf('inventario-%s-%s.sql.gz', now()->format('Ymd-His'), bin2hex(random_bytes(3)));
        $path = $this->validatedPath($name);
        $this->disk->makeDirectory($this->directory());
        $temporary = tempnam($this->disk->path($this->directory()), '.partial-');
        if (! $temporary) {
            throw new RuntimeException('El directorio de respaldos no permite escritura.');
        }
        try {
            $write($temporary);
            $this->verify($temporary);
            if (! rename($temporary, $this->disk->path($path))) {
                throw new RuntimeException('No se pudo publicar el respaldo.');
            }
        } finally {
            if (file_exists($temporary)) {
                unlink($temporary);
            }
        }

        return $this->details($path);
    }

    public function absolutePath(string $name): string
    {
        $path = $this->validatedPath($name);
        if (! $this->disk->exists($path) || is_link($this->disk->path($path))) {
            throw new RuntimeException('El respaldo solicitado no existe.');
        }

        return $this->disk->path($path);
    }

    public function restore(string $name): void
    {
        $this->ensurePostgres();
        $this->ensureBinaryAvailable((string) config('backups.psql_binary'), 'psql');
        $sql = tmpfile();
        if (! $sql) {
            throw new RuntimeException('No se pudo preparar la restauración.');
        }
        try {
            $this->verify($this->absolutePath($name), $sql);
            fflush($sql);
            $process = new Process($this->restoreCommand(stream_get_meta_data($sql)['uri']), null, $this->processEnvironment());
            $process->setTimeout((int) config('backups.timeout'));
            $process->run();
            if (! $process->isSuccessful()) {
                throw new DatabaseRestoreException('No se pudo restaurar la base de datos. '.$process->getErrorOutput(), $process->getExitCode() === 3);
            }
        } finally {
            fclose($sql);
        }
    }

    public function restoreSafely(string $name, string $safetyBackup): void
    {
        // psql revierte el esquema y los datos juntos. No sobrescribir cambios concurrentes
        // reproduciendo otra copia después de una transacción fallida.
        $this->verify($this->absolutePath($safetyBackup));
        try {
            $this->restore($name);
        } catch (DatabaseRestoreException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new DatabaseRestoreException('Restauración interrumpida. Se conserva el respaldo preventivo '.$safetyBackup, false, $exception);
        }
    }

    private function key(): string
    {
        $key = config('backups.signing_key') ?: config('app.key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('No se ha configurado una clave válida para firmar respaldos.');
        }

        return hash_hkdf('sha256', $key, 32, 'inventario.database-backup.v1');
    }

    // La firma abarca todo el SQL. Solo se entrega a psql la copia verificada.
    private function verify(string $path, $output = null): void
    {
        if (file_get_contents($path, false, null, 0, 2) !== "\x1f\x8b") {
            throw new RuntimeException('El archivo no es GZIP.');
        }
        $stream = gzopen($path, 'rb');
        if (! $stream) {
            throw new RuntimeException('No se pudo leer el respaldo PostgreSQL.');
        }
        try {
            $header = gzgets($stream, 128);
            if (! $header || ! preg_match('/\A-- inventario-v1 ([a-f0-9]{64})\n\z/', $header, $matches)) {
                throw new RuntimeException('Se requiere un respaldo PostgreSQL firmado por esta instalación.');
            }
            $hash = hash_init('sha256', HASH_HMAC, $this->key());
            $size = 0;
            while (! gzeof($stream)) {
                $chunk = gzread($stream, 1024 * 1024);
                if ($chunk === false || ($chunk === '' && ! gzeof($stream))) {
                    throw new RuntimeException('Respaldo incompleto.');
                }
                if (! $size && ! str_contains(substr($chunk, 0, 65536), 'PostgreSQL database dump')) {
                    throw new RuntimeException('El archivo no contiene un respaldo PostgreSQL.');
                }
                $size += strlen($chunk);
                if ($size > config('backups.restore_max_bytes')) {
                    throw new RuntimeException('El respaldo descomprimido supera el tamaño permitido.');
                }
                hash_update($hash, $chunk);
                if ($output && fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('No se pudo preparar todo el respaldo.');
                }
            }
            if (! $size || ! hash_equals($matches[1], hash_final($hash))) {
                throw new RuntimeException('La firma del respaldo no es válida.');
            }
        } finally {
            gzclose($stream);
        }
    }

    public function delete(string $name): void
    {
        $path = $this->validatedPath($name);

        if (! $this->disk->exists($path)) {
            throw new RuntimeException('El respaldo solicitado no existe.');
        }

        if (! $this->disk->delete($path)) {
            throw new RuntimeException('No se pudo eliminar el archivo de respaldo.');
        }
    }

    /** @return array{name: string, path: string, size: int, created_at: DateTimeImmutable, checksum: string} */
    private function details(string $path): array
    {
        return [
            'name' => basename($path),
            'path' => $path,
            'size' => (int) $this->disk->size($path),
            'created_at' => (new DateTimeImmutable)->setTimestamp($this->disk->lastModified($path)),
            'checksum' => hash_file('sha256', $this->disk->path($path)) ?: '',
        ];
    }

    /** @return list<string> */
    private function dumpCommand(): array
    {
        $db = $this->database();

        return [(string) config('backups.pg_dump_binary', 'pg_dump'), '--host='.(string) $db['host'], '--port='.(string) $db['port'], '--username='.(string) $db['username'], '--dbname='.(string) $db['database'], '--no-password', '--clean', '--if-exists', '--no-owner', '--no-privileges', '--format=plain'];
    }

    /** @return list<string> */
    // Clear the destination schema inside the same transaction as the dump.
    // Local-only foreign keys otherwise prevent pg_dump --clean from dropping old tables.
    private function restoreCommand(string $path): array
    {
        $db = $this->database();

        return [(string) config('backups.psql_binary', 'psql'), '--host='.(string) $db['host'], '--port='.(string) $db['port'], '--username='.(string) $db['username'], '--dbname='.(string) $db['database'], '--no-password', '--no-psqlrc', '--set=ON_ERROR_STOP=1', '--single-transaction', '--command=DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;', '--file='.$path, '--command='.$this->verificationSql()];
    }

    /** @return array<string, string> */
    private function processEnvironment(): array
    {
        $db = $this->database();

        return ['PGPASSWORD' => (string) $db['password'], 'PGSSLMODE' => (string) ($db['sslmode'] ?? 'prefer')];
    }

    private function database(): array
    {
        return (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.pgsql'));
    }

    private function validatedPath(string $name): string
    {
        if (! preg_match(self::NAME, $name)) {
            throw new RuntimeException('El nombre del respaldo no es válido.');
        }

        return $this->directory().'/'.$name;
    }

    private function directory(): string
    {
        $path = trim((string) config('backups.path'), '/');
        if (! $path || str_contains($path, '..') || str_contains($path, '\\')) {
            throw new RuntimeException('La ruta privada de respaldos no es válida.');
        }

        return $path;
    }

    private function ensurePostgres(): void
    {
        if (config('database.default') !== 'pgsql') {
            throw new RuntimeException('El módulo de respaldos está configurado para PostgreSQL.');
        }
    }

    private function verificationSql(): string
    {
        $tables = array_values((array) config('backups.required_tables', []));

        if ($tables === []) {
            throw new RuntimeException('No hay tablas configuradas para verificar la restauración.');
        }

        $quotedTables = implode(', ', array_map(
            static fn (string $table): string => "'".str_replace("'", "''", $table)."'",
            $tables,
        ));
        $count = count($tables);

        return 'DO $verification$ BEGIN '
            ."IF (SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname = 'public' AND tablename IN ({$quotedTables})) <> {$count} THEN "
            ."RAISE EXCEPTION 'La restauración no contiene todas las tablas requeridas.'; END IF; "
            ."IF (SELECT count(*) FROM public.migrations) < 1 THEN RAISE EXCEPTION 'El respaldo no contiene migraciones.'; END IF; "
            .'END $verification$;';
    }

    private function ensureBinaryAvailable(string $binary, string $label): void
    {
        try {
            $process = new Process([$binary, '--version']);
            $process->setTimeout(10);
            $process->run();
        } catch (\Throwable $exception) {
            throw new RuntimeException("El ejecutable {$label} no está instalado o no está disponible para PHP.", 0, $exception);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException("El ejecutable {$label} no está disponible: ".trim($process->getErrorOutput()));
        }
    }
}
