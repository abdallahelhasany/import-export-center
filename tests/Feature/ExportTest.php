<?php

namespace Tests\Feature;

use App\Exports\ProductExporter;
use App\Imports\ProductSchema;
use App\Imports\SpreadsheetReader;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsImports;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use BuildsImports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function seedProducts(): void
    {
        Product::factory()->create(['sku' => 'E-1', 'name' => 'Kettle', 'category' => 'Kitchen', 'price' => '30.00', 'stock' => 5, 'active' => true]);
        Product::factory()->create(['sku' => 'E-2', 'name' => 'مصباح', 'category' => 'Office', 'price' => '12.50', 'stock' => 0, 'active' => false]);
        Product::factory()->create(['sku' => 'E-3', 'name' => 'Pan, "large"', 'category' => 'Kitchen', 'price' => '45.25', 'stock' => 9, 'active' => true]);
    }

    private function readBack(string $path, string $format): array
    {
        return (new SpreadsheetReader($path, $format))->slice(1, 100000);
    }

    public function test_csv_export_contains_only_the_chosen_columns_in_a_stable_order(): void
    {
        $this->seedProducts();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/export', ['format' => 'csv', 'columns' => ['price', 'sku']]);
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', $response->headers->get('Content-Disposition'));

        $lines = array_values(array_filter(preg_split('/\r?\n/', ltrim($response->streamedContent(), "\xEF\xBB\xBF"))));
        $this->assertSame(['SKU,Price', 'E-1,30.00', 'E-2,12.50', 'E-3,45.25'], $lines);
    }

    public function test_filters_limit_the_exported_rows(): void
    {
        $this->seedProducts();
        $user = User::factory()->create();

        $kitchen = $this->actingAs($user)->post('/export', ['format' => 'csv', 'columns' => ['sku'], 'category' => 'Kitchen'])->streamedContent();
        $this->assertStringContainsString('E-1', $kitchen);
        $this->assertStringContainsString('E-3', $kitchen);
        $this->assertStringNotContainsString('E-2', $kitchen);

        $active = $this->actingAs($user)->post('/export', ['format' => 'csv', 'columns' => ['sku'], 'only_active' => '1'])->streamedContent();
        $this->assertStringNotContainsString('E-2', $active);
    }

    public function test_export_validates_format_and_columns(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/export', ['format' => 'pdf', 'columns' => ['sku']])->assertSessionHasErrors('format');
        $this->actingAs($user)->post('/export', ['format' => 'csv'])->assertSessionHasErrors('columns');
        $this->actingAs($user)->post('/export', ['format' => 'csv', 'columns' => ['password']])->assertSessionHasErrors('columns.0');
    }

    public function test_the_export_page_renders_with_every_column_choice(): void
    {
        $this->seedProducts();

        $this->actingAs(User::factory()->create())->get('/export')
            ->assertOk()
            ->assertSee('Export products')
            ->assertSee('Created at')
            ->assertSee('Kitchen');
    }

    public function test_csv_round_trip_restores_the_same_products(): void
    {
        $this->seedProducts();
        $before = Product::query()->orderBy('id')->get(['sku', 'name', 'category', 'price', 'stock', 'active'])->toArray();
        $path = tempnam(sys_get_temp_dir(), 'rt-').'.csv';

        $count = app(ProductExporter::class)->write($path, 'csv', ['sku', 'name', 'category', 'price', 'stock', 'active']);
        $this->assertSame(3, $count);
        Product::query()->delete();

        $file = new UploadedFile($path, 'export.csv', 'text/csv', null, true);
        $run = $this->queuedRun($file, mapping: ProductSchema::guessMapping((new SpreadsheetReader($path, 'csv'))->headers()));
        $this->drain($run);

        $this->assertSame(3, $run->fresh()->created_count);
        $this->assertSame(0, $run->fresh()->failed_count);
        $after = Product::query()->orderBy('id')->get(['sku', 'name', 'category', 'price', 'stock', 'active'])->toArray();
        $this->assertEquals($before, $after);
    }

    public function test_xlsx_round_trip_restores_the_same_products(): void
    {
        $this->seedProducts();
        $before = Product::query()->orderBy('id')->get(['sku', 'name', 'category', 'price', 'stock', 'active'])->toArray();
        $path = tempnam(sys_get_temp_dir(), 'rt-').'.xlsx';

        app(ProductExporter::class)->write($path, 'xlsx', ['sku', 'name', 'category', 'price', 'stock', 'active']);
        $rows = $this->readBack($path, 'xlsx');
        $this->assertSame(['SKU', 'Name', 'Category', 'Price', 'Stock', 'Active'], $rows[1]);
        $this->assertSame('Pan, "large"', $rows[4][1]);

        Product::query()->delete();
        $file = new UploadedFile($path, 'export.xlsx', null, null, true);
        $run = $this->queuedRun($file, mapping: ProductSchema::guessMapping($rows[1]));
        $this->drain($run);

        $this->assertSame(3, $run->fresh()->created_count);
        $this->assertEquals($before, Product::query()->orderBy('id')->get(['sku', 'name', 'category', 'price', 'stock', 'active'])->toArray());
    }

    public function test_xlsx_download_is_a_real_workbook(): void
    {
        $this->seedProducts();
        $response = $this->actingAs(User::factory()->create())->post('/export', ['format' => 'xlsx', 'columns' => ['sku', 'name']]);

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));
        $file = $response->baseResponse->getFile()->getPathname();
        $this->assertSame('PK', file_get_contents($file, false, null, 0, 2));
    }

    public function test_exporting_a_large_catalogue_streams_every_row(): void
    {
        Product::factory()->count(1200)->create();
        $path = tempnam(sys_get_temp_dir(), 'big-').'.csv';

        $count = app(ProductExporter::class)->write($path, 'csv', ['sku']);

        $this->assertSame(1200, $count);
        $this->assertSame(1201, count($this->readBack($path, 'csv')));
    }
}
