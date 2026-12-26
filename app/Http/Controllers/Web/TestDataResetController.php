<?php

namespace App\Http\Controllers\Web;

use App\Contracts\DatabaseBackupManager;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\TestDataReset;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class TestDataResetController extends Controller
{
    public function index(Request $request): View
    {
        $companies = CompanyContext::isGlobalAdmin($request->user())
            ? Company::orderBy('name')->get()
            : Company::whereKey($request->user()->company_id)->get();

        return view('backups.reset-test-data', compact('companies'));
    }

    public function store(Request $request, DatabaseBackupManager $backups, TestDataReset $reset): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => 'required|integer|exists:companies,id',
            'confirmation' => 'required|in:RESTABLECER',
            'password' => 'required|string',
        ]);
        abort_unless(CompanyContext::belongsToUser((int) $data['company_id'], $request->user()), 403);
        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña no es correcta.']);
        }

        try {
            $backup = $backups->create();
            $reset->run((int) $data['company_id']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo completar el restablecimiento. Los cambios de limpieza se cancelaron; revisa el registro del sistema.');
        }

        return redirect()->route('backups.index')->with('success', "Datos de prueba restablecidos. Respaldo previo: {$backup['name']}.");
    }
}
