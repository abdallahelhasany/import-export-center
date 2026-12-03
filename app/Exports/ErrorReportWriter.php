<?php

namespace App\Exports;

use App\Models\ImportRun;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer;

/** Writes the per-row error report of an import: row, column, value and reason. */
final class ErrorReportWriter
{
    public function write(ImportRun $run, string $path): int
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Row', 'Column', 'Value', 'Reason']));

        $count = 0;
        $run->errors()->reorder()->orderBy('row_number')->orderBy('id')->chunk(500, function ($errors) use ($writer, &$count): void {
            foreach ($errors as $error) {
                $writer->addRow(Row::fromValues([$error->row_number, $error->column, $this->safe((string) $error->value), $error->message]));
                $count++;
            }
        });

        $writer->close();

        return $count;
    }

    /** Stops a spreadsheet application from running a cell that starts like a formula. */
    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
