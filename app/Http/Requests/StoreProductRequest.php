<?php

namespace App\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    use ValidatesProductCatalogs;

    public function authorize(): bool
    {
        return ($this->user()?->can('products.create') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            ...$this->catalogRules(null),
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'income_extra_index' => ['sometimes', 'integer', 'min:0'],
            'primary_configured' => ['sometimes', 'boolean'],
            'extras' => ['sometimes', 'array'],
            'extras.*' => ['array:name,barcode,price,purchase_id,base_id,purchase_factor,fractional,box,box_price,batch,expiration,branches'],
            'extras.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'extras.*.barcode' => ['nullable', 'string', 'max:128', 'distinct'],
            'extras.*.purchase_id' => ['sometimes', 'required', 'integer', \Illuminate\Validation\Rule::exists('measurement_units', 'id')->where('company_id', \App\Support\CompanyContext::id())->whereIn('abbreviation', ['cj', 'und'])->where('is_active', true)->withoutTrashed()],
            'extras.*.base_id' => ['sometimes', 'required', 'integer'],
            'extras.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
