<?php

namespace Tests\Feature;

use App\Imports\ImportBatchProcessor;
use App\Jobs\ProcessImportBatch;
use App\Models\ImportRun;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsImports;
use Tests\TestCase;

class ImportFlowTest extends TestCase
{
    use BuildsImports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/imports')->assertRedirect('/login');
        $this->get('/products')->assertRedirect('/login');
        $this->post('/export')->assertRedirect('/login');
    }

    public function test_upload_creates_a_draft_with_headers_and_a_guessed_mapping(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/imports', ['file' => $this->csvFile($this->productRows(3))]);

        $run = ImportRun::query()->firstOrFail();
        $response->assertRedirect(route('imports.mapping', $run));
        $this->assertSame('draft', $run->status);
        $this->assertSame(['SKU', 'Name', 'Category', 'Price', 'Stock', 'Active'], $run->headers);
        Storage::disk('local')->assertExists($run->stored_path);

        $this->actingAs($user)->get(route('imports.mapping', $run))
            ->assertOk()
            ->assertSee('Map columns')
            ->assertSee('Product 1');
    }

    public function test_upload_rejects_other_file_types_and_unreadable_files(): void
    {
        $user = User::factory()->create();
        $pdf = UploadedFile::fake()->create('report.pdf', 10, 'application/pdf');
        $this->actingAs($user)->post('/imports', ['file' => $pdf])->assertSessionHasErrors('file');

        $empty = UploadedFile::fake()->createWithContent('empty.csv', '');
        $this->actingAs($user)->post('/imports', ['file' => $empty])->assertSessionHasErrors('file');

        $broken = UploadedFile::fake()->createWithContent('broken.xlsx', 'this is not a zip archive');
        $this->actingAs($user)->post('/imports', ['file' => $broken])->assertSessionHasErrors('file');

        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_mapping_must_cover_required_fields_and_use_each_column_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/imports', ['file' => $this->csvFile($this->productRows(2))]);
        $run = ImportRun::query()->firstOrFail();

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => ['sku' => 0, 'name' => 1], 'batch_size' => 100])
            ->assertSessionHasErrors('mapping.price');

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => ['sku' => 0, 'name' => 0, 'price' => 3], 'batch_size' => 100])
            ->assertSessionHasErrors('mapping');

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => ['sku' => 0, 'name' => 1, 'price' => 99], 'batch_size' => 100])
            ->assertSessionHasErrors('mapping.price');

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => $this->defaultMapping(), 'batch_size' => 7])
            ->assertSessionHasErrors('batch_size');

        $this->assertSame('draft', $run->fresh()->status);
        $this->assertSame(0, Product::query()->count());
    }

    public function test_starting_an_import_through_the_ui_imports_everything_and_reports_counts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/imports', ['file' => $this->csvFile($this->productRows(30))]);
        $run = ImportRun::query()->firstOrFail();

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => $this->defaultMapping(), 'batch_size' => 25])
            ->assertRedirect(route('imports.show', $run));

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame(30, $run->total_rows);
        $this->assertSame(30, $run->processed_rows);
        $this->assertSame(30, $run->created_count);
        $this->assertSame(0, $run->failed_count);
        $this->assertSame(31, $run->cursor);
        $this->assertSame(30, Product::query()->count());

        $product = Product::query()->where('sku', 'SKU-0007')->firstOrFail();
        $this->assertSame('Product 7', $product->name);
        $this->assertSame('7.50', $product->price);
        $this->assertSame(7, $product->stock);
        $this->assertTrue($product->active);

        $this->actingAs($user)->get(route('imports.show', $run))->assertOk()->assertSee('Completed')->assertSee('100');
    }

    public function test_starting_queues_the_first_batch_job(): void
    {
        $run = $this->queuedRun($this->csvFile($this->productRows(5)));

        Queue::assertPushed(ProcessImportBatch::class, fn ($job) => $job->runId === $run->id);
        $this->assertSame('queued', $run->status);
        $this->assertSame(0, Product::query()->count());
    }

    public function test_the_batch_size_controls_how_many_rows_each_batch_takes(): void
    {
        $run = $this->queuedRun($this->csvFile($this->productRows(7)), batchSize: 3);

        $processor = app(ImportBatchProcessor::class);

        $this->assertTrue($processor->process($run->id));
        $this->assertSame(3, $run->fresh()->processed_rows);
        $this->assertSame(4, $run->fresh()->cursor);
        $this->assertSame(3, Product::query()->count());
        $this->assertSame('running', $run->fresh()->status);

        $this->assertTrue($processor->process($run->id));
        $this->assertSame(6, $run->fresh()->processed_rows);

        $this->assertFalse($processor->process($run->id));
        $run->refresh();
        $this->assertSame(7, $run->processed_rows);
        $this->assertSame(0, $run->remainingRows());
        $this->assertSame('completed', $run->status);
        $this->assertSame(7, Product::query()->count());

        // A finished run is never processed again.
        $this->assertFalse($processor->process($run->id));
        $this->assertSame(7, Product::query()->count());
    }

    public function test_columns_are_mapped_by_choice_not_by_position(): void
    {
        $rows = [
            ['Notes', 'Price (EGP)', 'Item', 'Label'],
            ['ignore me', '10.00', 'abc-1', 'Desk lamp'],
            ['ignore me', '12.50', 'abc-2', 'Floor lamp'],
        ];
        $run = $this->queuedRun($this->csvFile($rows), mapping: ['sku' => 2, 'name' => 3, 'price' => 1]);
        $this->drain($run);

        $this->assertSame(['ABC-1', 'ABC-2'], Product::query()->orderBy('id')->pluck('sku')->all());
        $lamp = Product::query()->where('sku', 'ABC-2')->firstOrFail();
        $this->assertSame('Floor lamp', $lamp->name);
        $this->assertSame('12.50', $lamp->price);
        $this->assertSame(0, $lamp->stock);
        $this->assertTrue($lamp->active);
        $this->assertNull($lamp->category);
    }

    public function test_a_bad_row_among_good_ones_is_reported_and_never_aborts_the_run(): void
    {
        $rows = $this->productRows(6);
        $rows[2][3] = 'twelve';        // row 3: bad price
        $rows[4][0] = '';              // row 5: missing SKU
        $rows[5][4] = '-4';            // row 6: bad stock
        $rows[5][5] = 'maybe';         // row 6: bad active as well
        $run = $this->queuedRun($this->csvFile($rows), batchSize: 2);

        $this->drain($run);
        $run->refresh();

        $this->assertSame('completed', $run->status);
        $this->assertSame(6, $run->processed_rows);
        $this->assertSame(3, $run->failed_count);
        $this->assertSame(3, $run->created_count);
        $this->assertSame(3, Product::query()->count());
        $this->assertFalse(Product::query()->where('sku', 'SKU-0002')->exists());

        $errors = $run->errors()->get()->map(fn ($e) => [$e->row_number, $e->column, $e->value, $e->message])->all();
        $this->assertSame([
            [3, 'Price', 'twelve', 'Price must be a plain amount such as 19.99 (no currency sign, at most 2 decimals).'],
            [5, 'SKU', '', 'SKU is required but empty.'],
            [6, 'Stock', '-4', 'Stock must be a whole number of 0 or more.'],
            [6, 'Active', 'maybe', 'Active must be yes/no, true/false or 1/0.'],
        ], $errors);
    }

    public function test_the_error_report_download_names_row_column_and_reason(): void
    {
        $rows = $this->productRows(3);
        $rows[1][3] = '$19.99';
        $rows[3][1] = '';
        $user = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($rows), $user);
        $this->drain($run);

        $response = $this->actingAs($user)->get(route('imports.errors', $run));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $body = $response->streamedContent();
        $lines = array_values(array_filter(preg_split('/\r?\n/', ltrim($body, "\xEF\xBB\xBF"))));

        $this->assertSame('Row,Column,Value,Reason', $lines[0]);
        $first = str_getcsv($lines[1], escape: '');
        $this->assertSame(['2', 'Price', '$19.99'], array_slice($first, 0, 3));
        $this->assertStringContainsString('must be a plain amount', $first[3]);
        $this->assertSame(['4', 'Name', '', 'Name is required but empty.'], str_getcsv($lines[2], escape: ''));
        $this->assertCount(3, $lines);
    }

    public function test_the_error_report_neutralises_formula_values(): void
    {
        $rows = $this->productRows(1);
        $rows[1][3] = '=1+1';
        $user = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($rows), $user);
        $this->drain($run);

        $body = $this->actingAs($user)->get(route('imports.errors', $run))->streamedContent();

        $this->assertStringContainsString("'=1+1", $body);
    }

    public function test_blank_rows_are_skipped_and_do_not_shift_row_numbers(): void
    {
        $rows = [self::HEADER,
            ['A-1', 'First', 'Kitchen', '1.00', '1', 'yes'],
            ['', '', '', '', '', ''],
            ['A-2', 'Third', 'Kitchen', 'oops', '1', 'yes'],
            ['A-3', 'Fourth', 'Kitchen', '3.00', '1', 'yes'],
        ];
        $run = $this->queuedRun($this->csvFile($rows));
        $this->drain($run);
        $run->refresh();

        $this->assertSame(4, $run->total_rows);
        $this->assertSame(1, $run->skipped_count);
        $this->assertSame(2, $run->created_count);
        $this->assertSame(1, $run->failed_count);
        $this->assertSame(4, $run->errors()->firstOrFail()->row_number);
    }

    public function test_xlsx_files_import_with_native_numbers_and_booleans(): void
    {
        $rows = [self::HEADER,
            ['X-1', 'Spreadsheet item', 'Office', 19.5, 12, true],
            ['X-2', 'Whole number price', 'Office', 20, 3.0, false],
        ];
        $user = User::factory()->create();
        $this->actingAs($user)->post('/imports', ['file' => $this->xlsxFile($rows)]);
        $run = ImportRun::query()->firstOrFail();
        $this->assertSame('xlsx', $run->format);

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => $this->defaultMapping(), 'batch_size' => 25]);

        $this->assertSame('completed', $run->fresh()->status);
        $a = Product::query()->where('sku', 'X-1')->firstOrFail();
        $this->assertSame('19.50', $a->price);
        $this->assertSame(12, $a->stock);
        $this->assertTrue($a->active);
        $b = Product::query()->where('sku', 'X-2')->firstOrFail();
        $this->assertSame('20.00', $b->price);
        $this->assertSame(3, $b->stock);
        $this->assertFalse($b->active);
    }

    public function test_semicolon_separated_utf8_files_with_arabic_text_import(): void
    {
        $rows = [self::HEADER, ['AR-1', 'مصباح مكتب', 'الإضاءة', '45.00', '9', 'yes']];
        $file = $this->csvFile($rows, delimiter: ';');
        $run = $this->queuedRun($file);
        $this->assertSame(';', $run->delimiter);
        $this->drain($run);

        $this->assertSame('مصباح مكتب', Product::query()->where('sku', 'AR-1')->value('name'));
        $this->assertSame('الإضاءة', Product::query()->where('sku', 'AR-1')->value('category'));
    }

    public function test_a_semicolon_file_whose_quoted_header_holds_commas_keeps_its_columns(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv-');
        file_put_contents($path, "\"SKU\";\"Name, full, legal name\";\"Price, list\"\n\"Q-1\";\"Lamp, big\";\"9.50\"\n");
        $file = new UploadedFile($path, 'quoted-header.csv', 'text/csv', null, true);

        $run = $this->queuedRun($file, mapping: ['sku' => 0, 'name' => 1, 'price' => 2]);

        $this->assertSame(';', $run->delimiter);
        $this->assertSame(['SKU', 'Name, full, legal name', 'Price, list'], $run->headers);

        $this->drain($run);

        $product = Product::query()->where('sku', 'Q-1')->firstOrFail();
        $this->assertSame('Lamp, big', $product->name);
        $this->assertSame('9.50', $product->price);
    }

    public function test_skus_are_normalised_so_case_differences_do_not_duplicate(): void
    {
        $this->drain($this->queuedRun($this->csvFile([self::HEADER, ['abc-1', 'Lower', 'Kitchen', '5.00', '1', 'yes']])));
        $this->drain($this->queuedRun($this->csvFile([self::HEADER, ['ABC-1', 'Upper', 'Kitchen', '6.00', '2', 'yes']])));

        $this->assertSame(1, Product::query()->count());
        $this->assertSame('Upper', Product::query()->firstOrFail()->name);
    }

    public function test_re_importing_the_same_file_changes_nothing_and_duplicates_nothing(): void
    {
        $rows = $this->productRows(12);
        $first = $this->queuedRun($this->csvFile($rows), batchSize: 5);
        $this->drain($first);
        $this->assertSame(12, $first->fresh()->created_count);

        $second = $this->queuedRun($this->csvFile($rows), batchSize: 5);
        $this->drain($second);
        $second->refresh();

        $this->assertSame(12, Product::query()->count());
        $this->assertSame(0, $second->created_count);
        $this->assertSame(0, $second->updated_count);
        $this->assertSame(12, $second->unchanged_count);
        $this->assertSame($first->file_hash, $second->file_hash);
    }

    public function test_re_importing_a_changed_file_updates_only_what_changed(): void
    {
        $rows = $this->productRows(4);
        $this->drain($this->queuedRun($this->csvFile($rows)));

        $rows[2][3] = '99.00';
        $rows[4][1] = 'Renamed';
        $second = $this->queuedRun($this->csvFile($rows));
        $this->drain($second);
        $second->refresh();

        $this->assertSame(2, $second->updated_count);
        $this->assertSame(2, $second->unchanged_count);
        $this->assertSame('99.00', Product::query()->where('sku', 'SKU-0002')->value('price'));
        $this->assertSame(4, Product::query()->count());
    }

    public function test_empty_optional_cells_keep_the_stored_values(): void
    {
        Product::factory()->create(['sku' => 'KEEP-1', 'name' => 'Old', 'category' => 'Garden', 'stock' => 50, 'active' => false, 'price' => 5]);
        $this->drain($this->queuedRun($this->csvFile([self::HEADER, ['KEEP-1', 'New name', '', '6.00', '', '']])));

        $p = Product::query()->where('sku', 'KEEP-1')->firstOrFail();
        $this->assertSame('New name', $p->name);
        $this->assertSame('Garden', $p->category);
        $this->assertSame(50, $p->stock);
        $this->assertFalse($p->active);
    }

    public function test_a_file_without_data_rows_cannot_be_started(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/imports', ['file' => $this->csvFile([self::HEADER])]);
        $run = ImportRun::query()->firstOrFail();

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => $this->defaultMapping(), 'batch_size' => 25])
            ->assertSessionHasErrors('mapping');
        $this->assertSame('draft', $run->fresh()->status);
    }

    public function test_a_run_cannot_be_started_twice(): void
    {
        $user = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($this->productRows(3)), $user);

        $this->actingAs($user)->post(route('imports.start', $run), ['mapping' => $this->defaultMapping(), 'batch_size' => 25])
            ->assertForbidden();
    }

    public function test_mapping_page_warns_when_the_same_file_was_imported_before(): void
    {
        $user = User::factory()->create();
        $rows = $this->productRows(3);
        $done = $this->queuedRun($this->csvFile($rows), $user);
        $this->drain($done);

        $this->actingAs($user)->post('/imports', ['file' => $this->csvFile($rows)]);
        $draft = ImportRun::query()->where('status', 'draft')->firstOrFail();

        $this->actingAs($user)->get(route('imports.mapping', $draft))
            ->assertOk()
            ->assertSee('already imported in run');
    }

    public function test_progress_endpoint_reports_live_numbers(): void
    {
        $user = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($this->productRows(10)), $user, batchSize: 4);
        app(ImportBatchProcessor::class)->process($run->id);

        $this->actingAs($user)->getJson(route('imports.progress', $run))
            ->assertOk()
            ->assertJson([
                'status' => 'running',
                'finished' => false,
                'total' => 10,
                'processed' => 4,
                'remaining' => 6,
                'created' => 4,
                'failed' => 0,
                'percent' => 40,
            ]);
    }

    public function test_history_lists_runs_with_stats_and_the_error_file_link(): void
    {
        $user = User::factory()->create();
        $rows = $this->productRows(3);
        $rows[1][3] = 'bad';
        $run = $this->queuedRun($this->csvFile($rows, 'march-products.csv'), $user);
        $this->drain($run);

        $this->actingAs($user)->get('/imports')
            ->assertOk()
            ->assertSee('march-products.csv')
            ->assertSee('Done with errors')
            ->assertSee(route('imports.errors', $run));
    }

    public function test_a_run_can_be_removed_but_imported_products_stay(): void
    {
        $user = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($this->productRows(3)), $user);
        $this->drain($run);
        $path = $run->stored_path;

        $this->actingAs($user)->delete(route('imports.destroy', $run))->assertRedirect(route('imports.index'));

        $this->assertNull(ImportRun::query()->find($run->id));
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(3, Product::query()->count());
    }

    public function test_the_bundled_sample_files_import_as_documented(): void
    {
        $csv = new UploadedFile(base_path('database/samples/products-sample.csv'), 'products-sample.csv', 'text/csv', null, true);
        $run = $this->queuedRun($csv, batchSize: 25, mapping: ['sku' => 0, 'name' => 1, 'category' => 2, 'price' => 3, 'stock' => 4, 'active' => 5]);
        $this->assertSame(3, $this->drain($run));
        $run->refresh();
        $this->assertSame([60, 54, 6], [$run->total_rows, $run->created_count, $run->failed_count]);
        $this->assertSame(7, $run->errors()->count());

        $xlsx = new UploadedFile(base_path('database/samples/products-sample.xlsx'), 'products-sample.xlsx', null, null, true);
        $second = $this->queuedRun($xlsx);
        $this->drain($second);
        $second->refresh();
        $this->assertSame([5, 4, 1], [$second->total_rows, $second->created_count, $second->failed_count]);
    }
}
