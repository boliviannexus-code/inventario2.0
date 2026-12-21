<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\CompanyContext;

class UpdateProductPresentationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('product-presentations.update') ?? false) && CompanyContext::canOperate($this->user());
    }

    public function rules(): array
    {
        $presentationId = $this->route('product_presentation')?->id ?? $this->route('product_presentation');
        $companyId = $this->route('product_presentation')->company_id;

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('presentations', 'name')->where(fn ($query) => $query->where('company_id', $companyId))->ignore($presentationId)],
            'units_per_package' => ['required', 'integer', 'min:1', 'max:1000000'],
            'measurement_unit_id' => ['required', 'integer', Rule::exists('measurement_units', 'id')
                ->where('company_id', $companyId)->where('is_active', true)->withoutTrashed()],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
