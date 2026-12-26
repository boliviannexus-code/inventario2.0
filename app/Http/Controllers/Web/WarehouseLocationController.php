<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\WarehouseLocation;
use App\Repositories\WarehouseRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WarehouseLocationController extends Controller
{
    public function __construct(private readonly WarehouseRepository $warehouses) {}

    public function index(): View
    {
        return view('inventory.locations.index', [
            'warehouses' => $this->warehouses->activeQuery()->withCount('locations')->paginate(15),
        ]);
    }

    public function show(int $warehouse): View
    {
        $warehouse = $this->warehouses->activeQuery()->findOrFail($warehouse);

        return view('inventory.locations.show', [
            'warehouse' => $warehouse,
            'locations' => $warehouse->locations()->orderByDesc('id')->paginate(15),
        ]);
    }

    public function store(Request $request, int $warehouse): RedirectResponse
    {
        $warehouse = $this->warehouses->activeQuery()->findOrFail($warehouse);
        $this->saveLocation($request, $warehouse->locations()->make());

        return to_route('inventory.locations.show', $warehouse)->with('success', 'Ubicación creada correctamente.');
    }

    public function edit(int $warehouse, int $location): View
    {
        $warehouse = $this->warehouses->activeQuery()->findOrFail($warehouse);

        return view('inventory.locations.edit', [
            'warehouse' => $warehouse,
            'location' => $warehouse->locations()->findOrFail($location),
        ]);
    }

    public function update(Request $request, int $warehouse, int $location): RedirectResponse
    {
        $warehouse = $this->warehouses->activeQuery()->findOrFail($warehouse);
        $this->saveLocation($request, $warehouse->locations()->findOrFail($location));

        return to_route('inventory.locations.show', $warehouse)->with('success', 'Ubicación actualizada correctamente.');
    }

    private function saveLocation(Request $request, WarehouseLocation $location): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'levels' => ['required', 'integer', 'between:1,2147483647'],
            'detail' => $location->exists ? ['exclude'] : ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Escribe el nombre de la ubicación.',
            'name.max' => 'El nombre admite hasta 120 caracteres.',
            'levels.required' => 'Indica el número de niveles.',
            'levels.integer' => 'Ingresa un número entero de niveles.',
            'levels.between' => 'La cantidad de niveles debe ser positiva y no superar 2147483647.',
            'detail.max' => 'El detalle admite hasta 2000 caracteres.',
        ]);

        if ($location->exists && (\App\Models\VariantBranch::where('warehouse_location_id', $location->id)->where('location_level', '>', $data['levels'])->exists() || \App\Models\InventoryStock::where('warehouse_location_id', $location->id)->where('location_level', '>', $data['levels'])->where('quantity', '!=', 0)->exists())) {
            throw ValidationException::withMessages(['levels' => 'Hay productos asignados a niveles superiores. Reasígnalos antes de reducir los niveles.']);
        }

        try {
            DB::transaction(fn () => $location->fill($data)->save());
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'warehouse_locations_name_unique')) {
                throw $e;
            }

            throw ValidationException::withMessages(['name' => 'Ya existe una ubicación con ese nombre en este almacén.']);
        }
    }
}
