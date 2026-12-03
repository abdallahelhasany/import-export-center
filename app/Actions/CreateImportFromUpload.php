<?php

namespace App\Actions;

use App\Imports\SpreadsheetReader;
use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Stores an uploaded file and creates a draft run holding its headers, ready for column mapping. */
final class CreateImportFromUpload
{
    public function handle(User $user, UploadedFile $file): ImportRun
    {
        $format = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $disk = config('imports.disk');
        $path = $file->storeAs(config('imports.directory'), Str::uuid().'.'.$format, $disk);

        $absolute = Storage::disk($disk)->path($path);
        $delimiter = $format === 'csv' ? SpreadsheetReader::detectDelimiter($absolute) : ',';

        try {
            $headers = (new SpreadsheetReader($absolute, $format, $delimiter))->headers();
        } catch (\Throwable) {
            Storage::disk($disk)->delete($path);
            throw ValidationException::withMessages(['file' => 'The file could not be read as a '.strtoupper($format).' spreadsheet.']);
        }

        $headers = array_map(fn ($h) => (string) $h, $headers);
        if ($headers === [] || implode('', $headers) === '') {
            Storage::disk($disk)->delete($path);
            throw ValidationException::withMessages(['file' => 'The first row must contain column headers.']);
        }

        return ImportRun::query()->create([
            'user_id' => $user->id,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'stored_path' => $path,
            'file_hash' => hash_file('sha256', $absolute),
            'format' => $format,
            'delimiter' => $delimiter,
            'headers' => $headers,
            'status' => ImportRun::DRAFT,
            'batch_size' => (int) config('imports.default_batch_size'),
        ]);
    }
}
