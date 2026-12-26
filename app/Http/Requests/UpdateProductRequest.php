<?php

namespace App\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    use ValidatesProductCatalogs;

    public function authorize(): bool
    {
        return ($this->user()?->can('products.update') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'standard_commercial' => ['sometimes', 'boolean'],
            ...$this->catalogRules($this->route('product')),
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->boolean('standard_commercial')) return;
            $product = $this->route('product');
            if ($product->productType?->code === 'MEDICINE') {
                $validator->errors()->add('standard_commercial', 'Este formulario corresponde a productos no medicinales.');
                return;
            }
            $rules = ['variant.name' => ['required', 'string', 'max:100']];
            if ($product->productType?->tracks_inventory && $product->productType?->code !== 'SERVICE') {
                $rules['variant.purchase_id'] = ['required', \Illuminate\Validation\Rule::exists('measurement_units', 'id')->where('company_id', $product->company_id)->whereIn('abbreviation', ['cj', 'und'])->where('is_active', true)->withoutTrashed()];
                $rules['variant.base_id'] = ['required', 'integer'];
            }
            $check = validator($this->all(), $rules);
            foreach ($check->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) $validator->errors()->add($field, $message);
            }
        });
    }

}
