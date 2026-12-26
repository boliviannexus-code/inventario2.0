<?php

namespace App\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('purchases.create') ?? false) && CompanyContext::canOperate($this->user());
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->origin) && preg_match('/^(supplier|manufacturer):([1-9][0-9]*)$/D', $this->origin, $match)) {
            $this->merge([$match[1].'_id' => $match[2]]);
        }
    }

    public function rules(): array
    {
        $companyId = CompanyContext::id($this->user());

        $supplierRule = Rule::exists('suppliers', 'id');
        $labRule = Rule::exists('manufacturers', 'id')->where('active', true)->withoutTrashed();
        $warehouseRule = Rule::exists('warehouses', 'id');
        $productRule = Rule::exists('products', 'id');
        $presentationRule = Rule::exists('presentations', 'id');

        if ($companyId !== null) {
            $labRule->where('company_id', $companyId);
            $supplierRule->where('company_id', $companyId);
            $warehouseRule->where('company_id', $companyId);
            $productRule->where('company_id', $companyId);
            $presentationRule->where('company_id', $companyId);
        }

        return [
            'entry_key' => ['required_with:entry_type,action', 'uuid'],
            'entry_type' => ['required_with:entry_key', 'in:purchase,initial,adjustment'],
            'action' => ['sometimes', 'in:draft,confirm'],
            'payment_condition' => ['nullable', 'in:cash,credit'],
            'payment_due_date' => ['nullable', 'date_format:Y-m-d'],
            'initial_payment' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'initial_payment_method' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:255'],
            'items.*.warehouse_location_id' => ['nullable', 'integer', 'min:1'],
            'items.*.location_level' => ['nullable', 'integer', 'min:1'],
            'origin' => ['nullable', 'string', 'regex:/^(supplier|manufacturer):[1-9][0-9]*$/D'],
            'supplier_id' => [Rule::requiredIf($this->input('action') !== 'draft' && $this->input('entry_type') === 'purchase' && ! $this->filled('manufacturer_id')), 'nullable', 'integer', 'prohibits:manufacturer_id', $supplierRule],
            'manufacturer_id' => ['nullable', 'integer', $labRule],
            'warehouse_id' => ['required', 'integer', $warehouseRule],
            'purchase_date' => ['required', 'date_format:Y-m-d'],
            'notes' => [Rule::requiredIf($this->input('action') !== 'draft' && $this->input('entry_type') === 'adjustment'), 'nullable', 'string'],
            'items' => $this->input('action') === 'draft' ? ['array'] : ['required', 'array', 'min:1'],
            'items.*.batch_number' => ['nullable', 'string', 'max:255'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d,Y-m'],
            'items.*.product_id' => ['required', 'integer', $productRule],
            'items.*.presentation_id' => ['required', 'integer', $presentationRule],
            'items.*.package_quantity' => ['required_unless:action,draft', 'nullable', 'integer', 'min:1'],
            'items.*.unit_price' => [
                ...($this->input('action') === 'draft' ? [] : ['required_without:items.*.line_total']),
                'prohibits:items.*.line_total', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99',
            ],
            'items.*.line_total' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Selecciona un laboratorio o distribuidor.',
            'supplier_id.prohibits' => 'Selecciona solo un laboratorio o un distribuidor.',
            'manufacturer_id.exists' => 'El laboratorio seleccionado no está disponible.',
            'origin.regex' => 'Selecciona un laboratorio o distribuidor válido.',
        ];
    }

    public function attributes(): array
    {
        return [
            'supplier_id' => 'distribuidor',
            'manufacturer_id' => 'laboratorio',
            'warehouse_id' => 'almacen destino',
            'purchase_date' => 'fecha de compra',
            'items' => 'detalle de productos',
            'items.*.product_id' => 'producto',
            'items.*.presentation_id' => 'presentacion',
            'items.*.package_quantity' => 'cantidad',
            'items.*.unit_price' => 'costo por presentación',
            'items.*.line_total' => 'costo total del producto',
        ];
    }
}
