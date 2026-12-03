<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'original_name', 'stored_path', 'file_hash', 'format', 'delimiter', 'headers', 'mapping',
    'status', 'batch_size', 'cursor', 'total_rows', 'processed_rows', 'created_count', 'updated_count',
    'unchanged_count', 'skipped_count', 'failed_count', 'resume_count', 'failure_message', 'started_at', 'finished_at',
])]
class ImportRun extends Model
{
    public const DRAFT = 'draft';

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'mapping' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportRowError::class)->orderBy('row_number')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::COMPLETED, self::FAILED], true);
    }

    /** Queued or running, but nothing has been committed for a while: the worker most likely died. */
    public function isStalled(): bool
    {
        return $this->isActive()
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subSeconds((int) config('imports.stall_after_seconds')));
    }

    public function canResume(): bool
    {
        return $this->status === self::FAILED || $this->isStalled();
    }

    public function remainingRows(): int
    {
        return max(0, $this->total_rows - $this->processed_rows);
    }

    public function percent(): int
    {
        if ($this->status === self::COMPLETED) {
            return 100;
        }

        return $this->total_rows === 0 ? 0 : (int) floor($this->processed_rows / $this->total_rows * 100);
    }

    public function hasErrors(): bool
    {
        return $this->failed_count > 0;
    }
}
