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
            'extras' => ['sometimes', 'array'],
            'extras.*' => ['array:name,barcode,price'],
            'extras.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'extras.*.barcode' => ['nullable', 'string', 'max:128', 'distinct'],
            'extras.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
