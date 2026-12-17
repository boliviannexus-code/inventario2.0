<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Contracts\DatabaseBackupManager;
use App\Exceptions\DatabaseRestoreException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteDatabaseBackupRequest;
use App\Http\Requests\DeleteDatabaseBackupsRequest;
use App\Http\Requests\RestoreDatabaseBackupRequest;
use App\Http\Requests\UploadDatabaseBackupRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class DatabaseBackupController extends Controller
{
    public function __construct(private readonly DatabaseBackupManager $backups) {}

    public function index(): View
    {
        return view('backups.index', ['backups' => $this->backups->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $backup = $this->backups->create();

            return back()->with('success', "Respaldo {$backup['name']} creado correctamente.");
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo crear el respaldo. Revisa los registros del servidor.');
        }
    }

    public function download(string $backup): BinaryFileResponse
    {
        try {
            $path = $this->backups->absolutePath($backup);
        } catch (\RuntimeException) {
            abort(404);
        }

        return response()->download($path, $backup, ['Content-Type' => 'application/gzip', 'Cache-Control' => 'private, no-store']);
    }

    public function restore(RestoreDatabaseBackupRequest $request, string $backup): RedirectResponse
    {
        try {
            $safetyBackup = $this->backups->create();
            $this->backups->restoreSafely($backup, $safetyBackup['name']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return redirect()->route('backups.index')->with('success', "Base de datos restaurada. Se creó antes el respaldo de seguridad {$safetyBackup['name']}.");
        } catch (DatabaseRestoreException $exception) {
            report($exception);

            return back()->with('error', $exception->safetyRecovered
                ? 'La restauración tuvo un error. El estado anterior fue recuperado automáticamente.'
                : 'La restauración no se confirmó. Se conserva la copia preventiva. Revisa el registro del sistema.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'La restauración no pudo completarse. Revisa el registro del sistema antes de reintentarlo.');
        }
    }

    public function uploadAndRestore(UploadDatabaseBackupRequest $request): RedirectResponse
    {
        try {
            $safetyBackup = $this->backups->create();
            $uploadedBackup = $this->backups->import($request->file('backup_file'));
            $this->backups->restoreSafely($uploadedBackup['name'], $safetyBackup['name']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return redirect()->route('backups.index')->with(
                'success',
                "Archivo {$uploadedBackup['name']} subido y restaurado. El respaldo preventivo es {$safetyBackup['name']}.",
            );
        } catch (DatabaseRestoreException $exception) {
            report($exception);

            return back()->with('error', $exception->safetyRecovered
                ? 'No se pudo aplicar el respaldo. El estado anterior fue recuperado automáticamente.'
                : 'La restauración no se confirmó. Se conserva la copia preventiva. Revisa el registro del sistema.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo restaurar el archivo subido. Verifica que sea una copia completa firmada por esta instalación.');
        }
    }

    public function destroySelected(DeleteDatabaseBackupsRequest $request): RedirectResponse
    {
        $deleted = 0;
        $selected = $request->validated('backups');

        foreach ($selected as $backup) {
            try {
                $this->backups->delete($backup);
                $deleted++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if ($deleted !== count($selected)) {
            return redirect()->route('backups.index')->with('error', "Se eliminaron {$deleted} de ".count($selected).' respaldos. No se pudieron eliminar los restantes.');
        }

        return redirect()->route('backups.index')->with('success', "Se eliminaron {$deleted} respaldos correctamente.");
    }

    public function destroy(DeleteDatabaseBackupRequest $request, string $backup): RedirectResponse
    {
        try {
            $this->backups->delete($backup);

            return redirect()->route('backups.index')->with('success', "Respaldo {$backup} eliminado correctamente.");
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo eliminar el respaldo seleccionado.');
        }
    }
}
