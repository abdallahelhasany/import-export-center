<?php

namespace App\Console\Commands;

use App\Actions\ResumeImport;
use App\Models\ImportRun;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ResumeImports extends Command
{
    protected $signature = 'imports:resume {run? : Resume one run by id; omit to resume every failed or stalled run}';

    protected $description = 'Re-queue failed or stalled imports so they continue from their last committed batch';

    public function handle(ResumeImport $resume): int
    {
        $runs = $this->argument('run')
            ? ImportRun::query()->whereKey($this->argument('run'))->get()
            : ImportRun::query()->whereIn('status', [ImportRun::FAILED, ImportRun::QUEUED, ImportRun::RUNNING])->get();

        if ($runs->isEmpty()) {
            $this->components->info('No matching imports.');

            return self::SUCCESS;
        }

        $resumed = 0;
        foreach ($runs as $run) {
            try {
                $resume->handle($run);
                $this->components->info("Run #{$run->id} re-queued after row {$run->cursor}.");
                $resumed++;
            } catch (ValidationException) {
                if ($this->argument('run')) {
                    $this->components->warn("Run #{$run->id} is {$run->status} and cannot be resumed.");

                    return self::FAILURE;
                }
            }
        }

        $this->components->info("{$resumed} import(s) resumed.");

        return self::SUCCESS;
    }
}
