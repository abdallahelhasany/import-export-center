<?php

namespace App\Imports;

use App\Models\ImportRowError;
use App\Models\ImportRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Processes one batch of an import run inside a single transaction.
 *
 * Product writes, error rows, counters and the cursor all commit together. If anything throws,
 * the whole batch rolls back and the cursor stays where it was, so a retry or a resume picks up
 * from the last committed batch. Row writes are upserts by SKU, so nothing is ever duplicated.
 */
final class ImportBatchProcessor
{
    public function __construct(
        private readonly RowValidator $validator,
        private readonly RowWriter $writer,
    ) {}

    /**
     * @return bool true when more batches remain
     */
    public function process(int $runId): bool
    {
        return DB::transaction(function () use ($runId): bool {
            /** @var ImportRun $run */
            $run = ImportRun::query()->lockForUpdate()->findOrFail($runId);

            if (! $run->isActive()) {
                return false;
            }

            $reader = new SpreadsheetReader(
                Storage::disk(config('imports.disk'))->path($run->stored_path),
                $run->format,
                $run->delimiter,
            );

            $mapping = $run->mapping ?? [];
            $headers = $run->headers;
            $rows = $reader->slice($run->cursor + 1, $run->batch_size);

            $tally = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
            $errorRows = [];
            $lastRow = $run->cursor;
            $now = now();

            foreach ($rows as $number => $cells) {
                $lastRow = $number;

                if ($reader->isBlank($cells)) {
                    $tally['skipped']++;

                    continue;
                }

                $values = [];
                foreach ($mapping as $field => $index) {
                    $values[$field] = $cells[$index] ?? '';
                }

                $result = $this->validator->validate($values);

                if ($result['errors'] !== []) {
                    $tally['failed']++;
                    foreach ($result['errors'] as $error) {
                        $column = (string) ($headers[$mapping[$error['field']]] ?? $error['field']);
                        $errorRows[] = [
                            'import_run_id' => $run->id,
                            'row_number' => $number,
                            'column' => $column,
                            'value' => mb_substr($error['value'], 0, 1000),
                            'message' => $column.' '.$error['message'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    continue;
                }

                $tally[$this->writer->write($result['clean'])]++;
            }

            if ($errorRows !== []) {
                ImportRowError::query()->upsert(
                    $errorRows,
                    ['import_run_id', 'row_number', 'column'],
                    ['value', 'message', 'updated_at'],
                );
            }

            $processed = $run->processed_rows + count($rows);
            $finished = $rows === [] || $lastRow - 1 >= $run->total_rows;

            $run->forceFill([
                'status' => $finished ? ImportRun::COMPLETED : ImportRun::RUNNING,
                'cursor' => $lastRow,
                'processed_rows' => $processed,
                'created_count' => $run->created_count + $tally['created'],
                'updated_count' => $run->updated_count + $tally['updated'],
                'unchanged_count' => $run->unchanged_count + $tally['unchanged'],
                'skipped_count' => $run->skipped_count + $tally['skipped'],
                'failed_count' => $run->failed_count + $tally['failed'],
                'failure_message' => null,
                'started_at' => $run->started_at ?? $now,
                'finished_at' => $finished ? $now : null,
            ])->save();

            return ! $finished;
        });
    }
}
