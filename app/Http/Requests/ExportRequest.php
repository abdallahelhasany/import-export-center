<?php

namespace App\Http\Requests;

use App\Imports\ProductSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['only_active' => $this->boolean('only_active')]);
    }

    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(['csv', 'xlsx'])],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['string', Rule::in(array_keys(ProductSchema::exportColumns()))],
            'category' => ['nullable', 'string', 'max:100'],
            'only_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['columns.required' => 'Choose at least one column to export.'];
    }
}
