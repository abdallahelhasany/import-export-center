<?php

namespace App\Actions;

use App\Jobs\ProcessImportBatch;
use App\Models\ImportRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Re-queues a failed or stalled import. It continues from the committed cursor, never from row 1. */
final class ResumeImport
{
    public function handle(ImportRun $run): ImportRun
    {
        DB::transaction(function () use (&$run): void {
            $run = ImportRun::query()->lockForUpdate()->findOrFail($run->id);

            if (! $run->canResume()) {
                throw ValidationException::withMessages(['run' => 'This import is not failed or stalled, so there is nothing to resume.']);
            }

            $run->forceFill([
                'status' => ImportRun::QUEUED,
                'failure_message' => null,
                'resume_count' => $run->resume_count + 1,
                'finished_at' => null,
            ])->save();
        });

        ProcessImportBatch::dispatch($run->id);

        return $run;
    }
}
