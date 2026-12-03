<?php

namespace Tests\Feature;

use App\Actions\CreateImportFromUpload;
use App\Actions\ResumeImport;
use App\Actions\StartImport;
use App\Imports\ImportBatchProcessor;
use App\Imports\ProductRowWriter;
use App\Imports\RowWriter;
use App\Jobs\ProcessImportBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\BuildsImports;
use Tests\TestCase;

class ResumeImportTest extends TestCase
{
    use BuildsImports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** A writer that works until it has written $after rows, then throws, like a worker dying mid-batch. */
    private function dyingWriter(\ArrayObject $counter, int $after): RowWriter
    {
        return new class($counter, $after, new ProductRowWriter) implements RowWriter
        {
            public function __construct(private \ArrayObject $counter, private int $after, private RowWriter $inner) {}

            public function write(array $attributes): string
            {
                $this->counter['written']++;
                if ($this->counter['written'] > $this->after) {
                    throw new RuntimeException('Worker killed');
                }

                return $this->inner->write($attributes);
            }
        };
    }

    public function test_an_interrupted_batch_rolls_back_and_the_cursor_stays_on_the_last_committed_batch(): void
    {
        $run = $this->queuedRun($this->csvFile($this->productRows(10)), batchSize: 4);

        // Batch 1 (rows 2-5) commits, then the worker dies after 2 writes of batch 2.
        $this->assertTrue(app(ImportBatchProcessor::class)->process($run->id));
        $counter = new \ArrayObject(['written' => 0]);
        $this->app->bind(RowWriter::class, fn () => $this->dyingWriter($counter, 2));

        try {
            app(ImportBatchProcessor::class)->process($run->id);
            $this->fail('The batch should have thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Worker killed', $e->getMessage());
        }

        $run->refresh();
        $this->assertSame(5, $run->cursor, 'cursor is the last row of the committed batch');
        $this->assertSame(4, $run->processed_rows);
        $this->assertSame(4, $run->created_count);
        $this->assertSame(4, Product::query()->count(), 'the two rows written inside the dead batch were rolled back');
    }

    public function test_a_failed_run_resumes_from_the_last_committed_batch_without_duplicates(): void
    {
        $user = User::factory()->create();
        $rows = $this->productRows(10);
        $rows[7][3] = 'bad';  // row 8, inside the batch that will be redone: its error must not be recorded twice
        $run = $this->queuedRun($this->csvFile($rows), $user, batchSize: 4);

        app(ImportBatchProcessor::class)->process($run->id);
        $counter = new \ArrayObject(['written' => 0]);
        $this->app->bind(RowWriter::class, fn () => $this->dyingWriter($counter, 2));
        try {
            app(ImportBatchProcessor::class)->process($run->id);
        } catch (RuntimeException) {
            (new ProcessImportBatch($run->id))->failed(new RuntimeException('Worker killed'));
        }

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame('Worker killed', $run->failure_message);
        $this->assertTrue($run->canResume());
        $this->actingAs($user)->get(route('imports.show', $run))->assertSee('Resume from row 6')->assertSee('stopped after row 5');

        // The worker is back. Resume from the UI.
        $this->app->bind(RowWriter::class, ProductRowWriter::class);
        Queue::fake();
        $this->actingAs($user)->post(route('imports.resume', $run))->assertRedirect(route('imports.show', $run));
        Queue::assertPushed(ProcessImportBatch::class, 1);

        $run->refresh();
        $this->assertSame('queued', $run->status);
        $this->assertSame(1, $run->resume_count);
        $this->assertSame(5, $run->cursor, 'resume continues after the committed batch, not from row 1');

        $this->drain($run);
        $run->refresh();

        $this->assertSame('completed', $run->status);
        $this->assertSame(10, $run->processed_rows);
        $this->assertSame(9, $run->created_count);
        $this->assertSame(1, $run->failed_count);
        $this->assertSame(9, Product::query()->count());
        $this->assertSame(9, Product::query()->distinct('sku')->count('sku'));
        $this->assertSame(1, $run->errors()->count());
        $this->assertNull($run->failure_message);
    }

    public function test_the_queued_job_end_to_end_fails_then_resumes_with_the_real_queue_path(): void
    {
        $user = User::factory()->create();
        $counter = new \ArrayObject(['written' => 0]);
        $this->app->bind(RowWriter::class, fn () => $this->dyingWriter($counter, 6));
        $run = app(CreateImportFromUpload::class)->handle($user, $this->csvFile($this->productRows(12)));

        try {
            // The sync queue runs batch 1 (4 rows), then batch 2 dies after 2 writes.
            app(StartImport::class)->handle($run, $this->defaultMapping(), 4);
            $this->fail('The job should have failed.');
        } catch (RuntimeException) {
            // expected: the queue rethrows after calling failed()
        }

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame(5, $run->cursor);
        $this->assertSame(4, Product::query()->count());

        $this->app->bind(RowWriter::class, ProductRowWriter::class);
        $this->actingAs($user)->post(route('imports.resume', $run));

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame(12, Product::query()->count());
        $this->assertSame(12, $run->created_count);
        $this->assertSame(12, $run->processed_rows);
    }

    public function test_a_stalled_run_can_be_resumed_but_a_live_one_cannot(): void
    {
        $user = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($this->productRows(6)), $user, batchSize: 2);
        app(ImportBatchProcessor::class)->process($run->id);

        $this->assertFalse($run->fresh()->canResume());
        $this->actingAs($user)->post(route('imports.resume', $run))->assertForbidden();

        $this->travel(5)->minutes();
        $stalled = $run->fresh();
        $this->assertTrue($stalled->isStalled());
        $this->assertTrue($stalled->canResume());
        $this->actingAs($user)->get(route('imports.show', $run))->assertSee('No progress for over');

        Queue::fake();
        $this->actingAs($user)->post(route('imports.resume', $run))->assertRedirect();
        $this->drain($run);
        $this->assertSame(6, Product::query()->count());
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_replaying_a_batch_that_was_already_applied_creates_nothing_twice(): void
    {
        $rows = $this->productRows(6);
        $rows[3][3] = 'bad';
        $run = $this->queuedRun($this->csvFile($rows), batchSize: 6);
        $this->drain($run);

        // Simulate a duplicate delivery of the same batch: rewind the cursor and run it again.
        $run->refresh()->forceFill(['status' => 'running', 'cursor' => 1, 'processed_rows' => 0, 'created_count' => 0, 'failed_count' => 0])->save();
        app(ImportBatchProcessor::class)->process($run->id);
        $run->refresh();

        $this->assertSame(5, Product::query()->count());
        $this->assertSame(5, $run->unchanged_count, 'rows already present are recognised, not recreated');
        $this->assertSame(0, $run->created_count);
        $this->assertSame(1, $run->errors()->count(), 'the same problem is not recorded twice');
    }

    public function test_only_failed_or_stalled_runs_can_be_resumed(): void
    {
        $run = $this->queuedRun($this->csvFile($this->productRows(3)));
        $this->drain($run);

        $this->expectException(ValidationException::class);
        app(ResumeImport::class)->handle($run->fresh());
    }

    public function test_the_resume_command_requeues_failed_and_stalled_runs_only(): void
    {
        $failed = $this->queuedRun($this->csvFile($this->productRows(6)), batchSize: 2);
        app(ImportBatchProcessor::class)->process($failed->id);
        $failed->forceFill(['status' => 'failed'])->save();

        $done = $this->queuedRun($this->csvFile($this->productRows(2, 50)));
        $this->drain($done);

        Queue::fake();
        $this->artisan('imports:resume')->assertSuccessful();

        Queue::assertPushed(ProcessImportBatch::class, fn ($job) => $job->runId === $failed->id);
        Queue::assertPushed(ProcessImportBatch::class, 1);
        $this->assertSame('queued', $failed->fresh()->status);

        $this->artisan('imports:resume', ['run' => $done->id])->assertFailed();
    }
}
