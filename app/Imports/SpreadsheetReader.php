<?php

namespace App\Imports;

use DateTimeInterface;
use Generator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Streams rows of a CSV or the first sheet of an XLSX with their real file row number
 * (the header is row 1). Empty rows are kept so numbers in error reports match the file.
 * Every cell comes back as a trimmed string.
 */
final class SpreadsheetReader
{
    public function __construct(
        private readonly string $path,
        private readonly string $format,
        private readonly string $delimiter = ',',
    ) {}

    public static function detectDelimiter(string $path): string
    {
        $lines = self::firstLines($path);

        if ($lines === []) {
            return ',';
        }

        // The header decides on its own, counting only separators outside quoted
        // cells: "Name, full";SKU;Price is semicolon separated even though the
        // quoted header holds two commas. When the header shows no separator at
        // all, the rows under it are the next best evidence.
        $header = array_shift($lines);

        return self::bestDelimiter([$header]) ?? self::bestDelimiter($lines) ?? ',';
    }

    /**
     * The separator that appears on every one of these lines, most often in total.
     *
     * @param  list<string>  $lines
     */
    private static function bestDelimiter(array $lines): ?string
    {
        if ($lines === []) {
            return null;
        }

        $best = null;
        $bestTotal = 0;

        foreach ([',', ';', "\t", '|'] as $candidate) {
            $total = 0;

            foreach ($lines as $line) {
                $count = substr_count(self::unquoted($line), $candidate);

                if ($count === 0) {
                    continue 2;
                }

                $total += $count;
            }

            if ($total > $bestTotal) {
                $best = $candidate;
                $bestTotal = $total;
            }
        }

        return $best;
    }

    /**
     * @return list<string>
     */
    private static function firstLines(string $path, int $limit = 10): array
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        $lines = [];

        try {
            while (count($lines) < $limit && ($line = fgets($handle)) !== false) {
                $line = rtrim($line, "\r\n");

                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        } finally {
            fclose($handle);
        }

        return $lines;
    }

    /** The line with the contents of quoted cells removed. */
    private static function unquoted(string $line): string
    {
        $out = '';
        $quoted = false;

        foreach (str_split($line) as $char) {
            if ($char === '"') {
                $quoted = ! $quoted;

                continue;
            }

            if (! $quoted) {
                $out .= $char;
            }
        }

        return $out;
    }

    /** @return list<string> */
    public function headers(): array
    {
        foreach ($this->rows(1, 1) as $cells) {
            return $cells;
        }

        return [];
    }

    /**
     * @return array<int, list<string>> keyed by file row number
     */
    public function slice(int $fromRow, int $limit): array
    {
        $out = [];
        foreach ($this->rows($fromRow, $limit) as $number => $cells) {
            $out[$number] = $cells;
        }

        return $out;
    }

    /** Number of rows after the header. */
    public function countDataRows(): int
    {
        $last = 0;
        foreach ($this->rows(1, PHP_INT_MAX) as $number => $cells) {
            if ($this->isBlank($cells)) {
                continue;
            }
            $last = $number;
        }

        return max(0, $last - 1);
    }

    /**
     * @return Generator<int, list<string>>
     */
    public function rows(int $fromRow, int $limit): Generator
    {
        $reader = $this->makeReader();
        $reader->open($this->path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $number = 0;
                $yielded = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $number++;
                    if ($number < $fromRow) {
                        continue;
                    }
                    if ($yielded >= $limit) {
                        break;
                    }
                    $yielded++;
                    yield $number => array_map($this->normalise(...), $row->toArray());
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    /** @param list<string> $cells */
    public function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }

    private function makeReader(): ReaderInterface
    {
        return $this->format === 'xlsx'
            ? new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true))
            : new CsvReader(new CsvOptions(SHOULD_PRESERVE_EMPTY_ROWS: true, FIELD_DELIMITER: $this->delimiter));
    }

    private function normalise(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) => $value == floor($value) && abs($value) < 1e15 ? (string) (int) $value : rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
            default => trim((string) $value),
        };
    }
}
