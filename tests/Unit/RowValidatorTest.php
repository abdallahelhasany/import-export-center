<?php

namespace Tests\Unit;

use App\Imports\RowValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RowValidatorTest extends TestCase
{
    public function test_a_valid_row_is_cleaned_and_normalised(): void
    {
        $result = (new RowValidator)->validate(['sku' => 'ab-1', 'name' => 'Lamp', 'category' => 'Home', 'price' => '9.5', 'stock' => '12', 'active' => 'No']);

        $this->assertSame([], $result['errors']);
        $this->assertEqualsCanonicalizing(['sku' => 'AB-1', 'name' => 'Lamp', 'category' => 'Home', 'price' => '9.50', 'stock' => 12, 'active' => false], $result['clean']);
    }

    public function test_empty_optional_cells_are_left_out(): void
    {
        $result = (new RowValidator)->validate(['sku' => 'A', 'name' => 'B', 'price' => '1', 'category' => '', 'stock' => '', 'active' => '']);

        $this->assertEqualsCanonicalizing(['sku' => 'A', 'name' => 'B', 'price' => '1.00'], $result['clean']);
    }

    #[DataProvider('badCells')]
    public function test_bad_cells_are_rejected_with_a_reason(string $field, string $value, string $expected): void
    {
        $values = ['sku' => 'A-1', 'name' => 'Lamp', 'price' => '1.00'];
        $values[$field] = $value;

        $result = (new RowValidator)->validate($values);

        $this->assertSame([], $result['clean']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame($field, $result['errors'][0]['field']);
        $this->assertSame($value, $result['errors'][0]['value']);
        $this->assertStringContainsString($expected, $result['errors'][0]['message']);
    }

    public static function badCells(): array
    {
        return [
            'empty sku' => ['sku', '', 'required'],
            'sku with space' => ['sku', 'A 1', 'letters, digits'],
            'sku too long' => ['sku', str_repeat('A', 65), 'too long'],
            'empty name' => ['name', '', 'required'],
            'long name' => ['name', str_repeat('n', 256), 'too long'],
            'text price' => ['price', 'free', 'plain amount'],
            'currency price' => ['price', '$5.00', 'plain amount'],
            'three decimals' => ['price', '5.001', 'plain amount'],
            'negative price' => ['price', '-1', 'plain amount'],
            'empty price' => ['price', '', 'required'],
            'decimal stock' => ['stock', '1.5', 'whole number'],
            'negative stock' => ['stock', '-3', 'whole number'],
            'odd active' => ['active', 'perhaps', 'yes/no'],
            'long category' => ['category', str_repeat('c', 101), 'too long'],
        ];
    }

    public function test_every_problem_in_a_row_is_reported(): void
    {
        $result = (new RowValidator)->validate(['sku' => '', 'name' => '', 'price' => 'x']);

        $this->assertSame(['sku', 'name', 'price'], array_column($result['errors'], 'field'));
    }
}
