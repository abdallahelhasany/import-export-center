<?php

namespace App\Http\Requests;

use App\Models\ImportRun;
use Illuminate\Foundation\Http\FormRequest;

class UploadImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', ImportRun::class);
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:'.config('imports.max_upload_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'file.extensions' => 'Upload a .csv or .xlsx file.',
            'file.max' => 'The file is larger than '.intdiv((int) config('imports.max_upload_kb'), 1024).' MB.',
        ];
    }
}
