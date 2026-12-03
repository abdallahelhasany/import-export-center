<?php

namespace App\Jobs;

use App\Imports\ImportBatchProcessor;
use App\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One job per batch. When rows remain the job queues its successor, so progress is visible
 * between batches and a dead worker loses at most the batch it was holding.
 */
class ProcessImportBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [3, 15];

    public function __construct(public readonly int $runId) {}

    public function handle(ImportBatchProcessor $processor): void
    {
        if ($processor->process($this->runId)) {
            self::dispatch($this->runId);
        }
    }

    public function failed(Throwable $e): void
    {
        ImportRun::query()
            ->whereKey($this->runId)
            ->whereIn('status', [ImportRun::QUEUED, ImportRun::RUNNING])
            ->update([
                'status' => ImportRun::FAILED,
                'failure_message' => mb_substr($e->getMessage(), 0, 1000),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
