<?php

namespace Tests\Concerns;

use App\Actions\CreateImportFromUpload;
use App\Actions\StartImport;
use App\Imports\ImportBatchProcessor;
use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Options;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

trait BuildsImports
{
    public const HEADER = ['SKU', 'Name', 'Category', 'Price', 'Stock', 'Active'];

    /** @param list<list<mixed>> $rows  first row is the header */
    protected function csvFile(array $rows, string $name = 'products.csv', string $delimiter = ',', bool $bom = true): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'csv-');
        $writer = new CsvWriter(new Options(FIELD_DELIMITER: $delimiter, SHOULD_ADD_BOM: $bom));
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    /** @param list<list<mixed>> $rows */
    protected function xlsxFile(array $rows, string $name = 'products.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-');
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** @return list<list<mixed>> header plus $count valid product rows SKU-0001.. */
    protected function productRows(int $count, int $from = 1): array
    {
        $rows = [self::HEADER];
        for ($i = $from; $i < $from + $count; $i++) {
            $rows[] = [sprintf('SKU-%04d', $i), "Product $i", 'Kitchen', number_format($i + 0.5, 2, '.', ''), $i, 'yes'];
        }

        return $rows;
    }

    protected function defaultMapping(): array
    {
        return ['sku' => 0, 'name' => 1, 'category' => 2, 'price' => 3, 'stock' => 4, 'active' => 5];
    }

    /** Creates a started run without executing any batch (the queue is faked). */
    protected function queuedRun(UploadedFile $file, ?User $user = null, int $batchSize = 100, ?array $mapping = null): ImportRun
    {
        Queue::fake();
        $user ??= User::factory()->create();
        $run = app(CreateImportFromUpload::class)->handle($user, $file);

        return app(StartImport::class)->handle($run, $mapping ?? $this->defaultMapping(), $batchSize);
    }

    /** Runs every batch of a started run, returning how many batches it took. */
    protected function drain(ImportRun $run): int
    {
        $batches = 0;
        do {
            $more = app(ImportBatchProcessor::class)->process($run->id);
            $batches++;
        } while ($more && $batches < 1000);

        return $batches;
    }
}
