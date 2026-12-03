<?php

namespace App\Http\Requests;

use App\Imports\ProductSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StartImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('run'));
    }

    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'integer', 'min:0'],
            'batch_size' => ['required', 'integer', Rule::in(config('imports.batch_sizes'))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $mapping = $this->normalisedMapping();
            $headerCount = count($this->route('run')->headers);

            foreach (ProductSchema::requiredKeys() as $key) {
                if (! isset($mapping[$key])) {
                    $validator->errors()->add("mapping.$key", ProductSchema::fields()[$key]['label'].' must be mapped to a column.');
                }
            }

            foreach ($mapping as $key => $index) {
                if ($index >= $headerCount) {
                    $validator->errors()->add("mapping.$key", 'That column does not exist in the file.');
                }
            }

            if (count($mapping) !== count(array_unique($mapping))) {
                $validator->errors()->add('mapping', 'A file column can be mapped to one field only.');
            }
        }];
    }

    /**
     * Mapping as field => column index, dropping unknown fields and unmapped (blank) entries.
     *
     * @return array<string, int>
     */
    public function normalisedMapping(): array
    {
        $mapping = [];
        foreach (array_keys(ProductSchema::fields()) as $key) {
            $value = $this->input("mapping.$key");
            if ($value !== null && $value !== '') {
                $mapping[$key] = (int) $value;
            }
        }

        return $mapping;
    }
}
