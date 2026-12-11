<?php

namespace Tests\Unit;

use App\Imports\SpreadsheetReader;
use PHPUnit\Framework\TestCase;

class SpreadsheetReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'reader-');
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    public function test_it_detects_each_supported_delimiter(): void
    {
        $this->assertSame(',', SpreadsheetReader::detectDelimiter($this->file("sku,name,price\nAB-1,Lamp,9.50\n")));
        $this->assertSame(';', SpreadsheetReader::detectDelimiter($this->file("sku;name;price\nAB-1;Lamp;9.50\n")));
        $this->assertSame("\t", SpreadsheetReader::detectDelimiter($this->file("sku\tname\tprice\nAB-1\tLamp\t9.50\n")));
        $this->assertSame('|', SpreadsheetReader::detectDelimiter($this->file("sku|name|price\nAB-1|Lamp|9.50\n")));
    }

    public function test_commas_inside_quoted_headers_do_not_make_a_semicolon_file_comma_separated(): void
    {
        $path = $this->file("\"Name, full, legal\";SKU;Price\n\"Lamp, big\";AB-1;9.50\n");

        $this->assertSame(';', SpreadsheetReader::detectDelimiter($path));
        $this->assertSame(['Name, full, legal', 'SKU', 'Price'], (new SpreadsheetReader($path, 'csv', ';'))->headers());
    }

    public function test_semicolons_inside_quoted_cells_do_not_make_a_comma_file_semicolon_separated(): void
    {
        $path = $this->file("sku,name\nAB-1,\"Lamp; big\"\nAB-2,\"Desk; small\"\n");

        $this->assertSame(',', SpreadsheetReader::detectDelimiter($path));
    }

    public function test_it_falls_back_to_the_rows_when_the_header_shows_no_separator(): void
    {
        $path = $this->file("Products export\nsku;name\nAB-1;Lamp\n");

        $this->assertSame(';', SpreadsheetReader::detectDelimiter($path));
    }

    public function test_blank_lines_do_not_confuse_detection(): void
    {
        $path = $this->file("sku;name\n\nAB-1;Lamp\n\n");

        $this->assertSame(';', SpreadsheetReader::detectDelimiter($path));
    }

    public function test_a_single_column_file_falls_back_to_a_comma(): void
    {
        $this->assertSame(',', SpreadsheetReader::detectDelimiter($this->file("sku\nAB-1\nAB-2\n")));
    }

    public function test_headers_are_trimmed_and_lose_the_byte_order_mark(): void
    {
        $path = $this->file("\xEF\xBB\xBF sku , name , price \nAB-1,Lamp,9.50\n");

        $this->assertSame(['sku', 'name', 'price'], (new SpreadsheetReader($path, 'csv', ','))->headers());
    }

    public function test_rows_keep_their_real_file_row_numbers(): void
    {
        $path = $this->file("sku,name\nAB-1,Lamp\n\nAB-2,Desk\n");
        $rows = (new SpreadsheetReader($path, 'csv', ','))->slice(1, 100);

        $this->assertSame([1, 2, 3, 4], array_keys($rows));
        $this->assertSame(['AB-1', 'Lamp'], $rows[2]);
        $this->assertSame([''], $rows[3]);
        $this->assertSame(['AB-2', 'Desk'], $rows[4]);
    }

    public function test_a_slice_starts_at_the_row_asked_for(): void
    {
        $path = $this->file("sku,name\nAB-1,Lamp\nAB-2,Desk\nAB-3,Rug\n");
        $rows = (new SpreadsheetReader($path, 'csv', ','))->slice(3, 1);

        $this->assertSame([3 => ['AB-2', 'Desk']], $rows);
    }

    public function test_the_data_row_count_includes_blank_rows_after_the_header(): void
    {
        $path = $this->file("sku,name\nAB-1,Lamp\n\nAB-2,Desk\n\n");

        $this->assertSame(3, (new SpreadsheetReader($path, 'csv', ','))->countDataRows());
    }
}
