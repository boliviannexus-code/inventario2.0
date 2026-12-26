<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Concentration;
use App\Models\Country;
use App\Models\Manufacturer;
use App\Models\PharmaceuticalForm;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\VariantComponent;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class MedicineCatalogController extends Controller
{
    public const CATALOGS = [
        'manufacturers' => [Manufacturer::class, 'Laboratorios'],
        'brands' => [Brand::class, 'Marcas'],
        'product-types' => [ProductType::class, 'Tipos de producto'],
        'pharmaceutical-forms' => [PharmaceuticalForm::class, 'Formas farmacéuticas'],
        'concentrations' => [Concentration::class, 'Concentraciones'],
    ];

    private function catalog(string $action, bool $form = false): array
    {
        $catalog = request()->segment(1);
        abort_unless(isset(self::CATALOGS[$catalog]) && CompanyContext::canOperate() && auth()->user()->can("$catalog.$action"), 403);
        [$model,$title] = self::CATALOGS[$catalog];
        $query = $model::where('company_id', CompanyContext::id());

        $countries = $catalog === 'manufacturers' && $form
            ? Country::orderBy('name')->get() : null;

        return compact('catalog', 'title', 'query', 'countries');
    }

    public function index()
    {
        return view('medicine-catalog.index', $this->catalog('view'));
    }

    public function data()
    {
        ['catalog' => $catalog,'query' => $query] = $this->catalog('view');

        if ($catalog === 'manufacturers') {
            $query->leftJoin('countries', 'countries.id', '=', 'manufacturers.country_id')
                ->select('manufacturers.*', 'countries.name as country_name');
        }
        $table = DataTables::eloquent($query);
        $status = in_array($catalog, ['brands', 'manufacturers', 'product-types'], true) ? 'active' : 'is_active';
        if ($catalog === 'product-types') {
            foreach (['tracks_inventory', 'requires_batch', 'requires_expiration'] as $field) {
                $table->editColumn($field, fn ($entry) => $entry->$field ? 'Sí' : 'No');
            }
        }

        if ($catalog === 'brands') {
            $table->editColumn('logo', fn (Brand $brand) => view('medicine-catalog.logo', compact('brand'))->render());
        }

        return $table->editColumn($status, fn ($entry) => $entry->$status ? 'Activo' : 'Inactivo')
            ->addColumn('actions', fn ($entry) => view('medicine-catalog.actions', ['catalog' => $catalog, 'entry' => $entry])->render())
            ->rawColumns(['actions', 'logo'])->toJson();
    }

    public function create()
    {
        return view('medicine-catalog.form', $this->catalog('create', true));
    }

    public function show(int $id)
    {
        return $this->form($id, true);
    }

    public function edit(int $id)
    {
        return $this->form($id, false);
    }

    private function form(int $id, bool $readonly)
    {
        $data = $this->catalog($readonly ? 'view' : 'update', true);
        $entry = $data['query']->findOrFail($id);
        abort_if(! $readonly && $entry instanceof Manufacturer && $entry->isGeneric(), 422, 'La opción Genérico es un registro predeterminado.');

        return view('medicine-catalog.form', $data + compact('entry', 'readonly'));
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id)
    {
        return $this->save($request, $id);
    }

    private function save(Request $request, ?int $id)
    {
        ['catalog' => $catalog,'query' => $query] = $this->catalog($id === null ? 'create' : 'update');
        $entry = $id === null ? $query->newModelInstance() : $query->findOrFail($id);
        abort_if($entry instanceof Manufacturer && $entry->exists && $entry->isGeneric(), 422, 'La opción Genérico es un registro predeterminado.');
        $company = CompanyContext::id();
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            ($entry instanceof ProductType || $entry instanceof Brand || $entry instanceof Manufacturer ? 'active' : 'is_active') => ['sometimes', 'boolean'],
        ];
        if (! ($entry instanceof Manufacturer)) {
            $rules['name'][] = Rule::unique($entry->getTable())->where('company_id', $company)->ignore($entry);
        }
        if ($entry instanceof ProductType) {
            foreach (['allows_fraction', 'requires_registration', 'tracks_inventory', 'requires_batch', 'requires_expiration'] as $field) {
                $rules[$field] = ['sometimes', 'boolean'];
            }
            $request->merge(['code' => strtoupper($request->string('code')->trim()->toString())]);
            $rules['code'] = ['required', 'string', 'max:50', 'regex:/^[A-Z][A-Z0-9_]*$/',
                Rule::unique('product_types')->where('company_id', $company)->ignore($entry)];
            if (isset(ProductType::DEFAULTS[$entry->code])) {
                $rules['code'][] = Rule::in([$entry->code]);
            }
        }
        if ($entry instanceof Manufacturer) {
            $rules['country_id'] = ['required', 'integer', Rule::exists('countries', 'id')];
            $rules['website'] = ['nullable', 'string', 'url:http,https', 'max:255'];
            $rules['name'][] = Rule::unique('manufacturers')->where('company_id', $company)
                ->where('country_id', $request->integer('country_id'))->ignore($entry);
        }
        if ($entry instanceof Brand) {
            $rules['description'] = ['nullable', 'string'];
            $rules['logo'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
            $rules['remove_logo'] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($rules);
        if ($entry instanceof ProductType) {
            if ($data['code'] === 'MEDICINE') {
                $data['requires_registration'] = true;
                $data['tracks_inventory'] = true;
            } elseif ($data['code'] === 'SERVICE') {
                $data['tracks_inventory'] = $data['allows_fraction'] = $data['requires_registration'] = false;
            }
        }
        $previous = $entry->logo ?? null;
        $uploaded = null;
        if ($entry instanceof Brand) {
            unset($data['remove_logo'], $data['logo']);
            if ($request->hasFile('logo')) {
                $uploaded = $request->file('logo')->store('brands/'.($company ?? 'global'), 'public');
                abort_unless($uploaded, 500, 'No se pudo guardar el logo.');
                $data['logo'] = $uploaded;
            } elseif ($request->boolean('remove_logo')) {
                $data['logo'] = null;
            }
        }
        try {
            $entry->fill($data + ['company_id' => $company])->saveOrFail();
        } catch (\Throwable $error) {
            if ($uploaded) {
                Storage::disk('public')->delete($uploaded);
            }
            throw $error;
        }
        if ($previous && $previous !== $entry->logo) {
            Storage::disk('public')->delete($previous);
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $entry->only('id', 'name')], $id ? 200 : 201);
        }

        return redirect()->route("$catalog.index")->with('success', 'Registro guardado.');
    }

    public function destroy(int $id)
    {
        ['catalog' => $catalog,'query' => $query] = $this->catalog('delete');
        $entry = $query->findOrFail($id);
        abort_if($entry instanceof Manufacturer && ($entry->isGeneric() || ProductVariant::whereManufacturerId($id)->exists()), 422, 'Hay variantes asociadas o es un registro predeterminado.');
        abort_if(($entry instanceof PharmaceuticalForm && ProductVariant::wherePharmaceuticalFormId($id)->exists())
            || ($entry instanceof Concentration && VariantComponent::whereConcentrationId($id)->exists()), 422, 'Hay variantes asociadas.');
        abort_if($entry->products()->withTrashed()->exists(), 422, 'Hay productos asociados. Puede desactivar el registro.');
        abort_if($entry instanceof ProductType && isset(ProductType::DEFAULTS[$entry->code]), 422, 'Puede desactivar los tipos predeterminados.');
        abort_if($entry instanceof ProductType && $entry->categories()->exists(), 422, 'Reasigne las categorías antes de eliminar el tipo.');
        $entry->delete();

        return redirect()->route("$catalog.index")->with('success', 'Registro eliminado.');
    }
}
