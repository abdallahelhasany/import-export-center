<?php

namespace App\Actions;

use App\Imports\SpreadsheetReader;
use App\Jobs\ProcessImportBatch;
use App\Models\ImportRun;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Locks in the column mapping and batch size, counts the rows and queues the first batch. */
final class StartImport
{
    /**
     * @param  array<string, int>  $mapping  field => zero-based column index
     */
    public function handle(ImportRun $run, array $mapping, int $batchSize): ImportRun
    {
        if (! $run->isDraft()) {
            throw ValidationException::withMessages(['mapping' => 'This import has already been started.']);
        }

        $reader = new SpreadsheetReader(
            Storage::disk(config('imports.disk'))->path($run->stored_path),
            $run->format,
            $run->delimiter,
        );
        $total = $reader->countDataRows();

        if ($total === 0) {
            throw ValidationException::withMessages(['mapping' => 'The file has no data rows below the header.']);
        }

        $run->forceFill([
            'mapping' => $mapping,
            'batch_size' => $batchSize,
            'total_rows' => $total,
            'cursor' => 1,
            'status' => ImportRun::QUEUED,
        ])->save();

        ProcessImportBatch::dispatch($run->id);

        return $run;
    }
}
