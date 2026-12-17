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

    public function rules(): array
    {
        $companyId = CompanyContext::id($this->user());

        $supplierRule = Rule::exists('suppliers', 'id');
        $warehouseRule = Rule::exists('warehouses', 'id');
        $productRule = Rule::exists('products', 'id');
        $presentationRule = Rule::exists('presentations', 'id');

        if ($companyId !== null) {
            $supplierRule->where('company_id', $companyId);
            $warehouseRule->where('company_id', $companyId);
            $productRule->where('company_id', $companyId);
            $presentationRule->where('company_id', $companyId);
        }

        return [
            'entry_key' => ['required_with:entry_type,action', 'uuid'],
            'entry_type' => ['required_with:entry_key', 'in:purchase,initial,adjustment'],
            'action' => ['sometimes', 'in:draft,confirm'],
            'document' => ['nullable', 'string', 'max:255'],
            'items.*.warehouse_location_id' => ['nullable', 'integer', 'min:1'],
            'supplier_id' => [Rule::requiredIf($this->input('action') !== 'draft' && $this->input('entry_type') === 'purchase'), 'nullable', 'integer', $supplierRule],
            'warehouse_id' => ['required', 'integer', $warehouseRule],
            'purchase_date' => ['required', 'date_format:Y-m-d'],
            'notes' => [Rule::requiredIf($this->input('action') !== 'draft' && $this->input('entry_type') === 'adjustment'), 'nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.batch_number' => ['nullable', 'string', 'max:255'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d,Y-m'],
            'items.*.product_id' => ['required', 'integer', $productRule],
            'items.*.presentation_id' => ['required', 'integer', $presentationRule],
            'items.*.package_quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required_unless:action,draft', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ];
    }

    public function attributes(): array
    {
        return [
            'supplier_id' => 'proveedor',
            'warehouse_id' => 'almacen destino',
            'purchase_date' => 'fecha de compra',
            'items' => 'detalle de productos',
            'items.*.product_id' => 'producto',
            'items.*.presentation_id' => 'presentacion',
            'items.*.package_quantity' => 'cantidad',
            'items.*.unit_price' => 'precio de la presentacion',
        ];
    }
}
