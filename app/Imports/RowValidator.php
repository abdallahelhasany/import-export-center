<?php

namespace App\Imports;

/**
 * Validates one mapped row and returns either clean attributes or a list of problems.
 *
 * An empty optional cell (category, stock, active) means "not provided": a new product gets the
 * default and an existing product keeps its stored value.
 */
final class RowValidator
{
    private const TRUE_WORDS = ['1', 'true', 'yes', 'y', 'active', 'enabled'];

    private const FALSE_WORDS = ['0', 'false', 'no', 'n', 'inactive', 'disabled'];

    /**
     * @param  array<string, string>  $values  field => raw cell text, only for mapped fields
     * @return array{clean: array<string, mixed>, errors: list<array{field: string, value: string, message: string}>}
     */
    public function validate(array $values): array
    {
        $errors = [];
        $clean = [];

        $problem = function (string $field, string $message) use (&$errors, $values): void {
            $errors[] = ['field' => $field, 'value' => $values[$field] ?? '', 'message' => $message];
        };

        if (array_key_exists('sku', $values)) {
            $sku = mb_strtoupper($values['sku']);
            if ($sku === '') {
                $problem('sku', 'is required but empty.');
            } elseif (mb_strlen($sku) > 64) {
                $problem('sku', 'is too long (limit 64 characters).');
            } elseif (! preg_match('/^[A-Z0-9][A-Z0-9._\-]*$/', $sku)) {
                $problem('sku', 'may only contain letters, digits, dot, dash and underscore.');
            } else {
                $clean['sku'] = $sku;
            }
        }

        if (array_key_exists('name', $values)) {
            if ($values['name'] === '') {
                $problem('name', 'is required but empty.');
            } elseif (mb_strlen($values['name']) > 255) {
                $problem('name', 'is too long (limit 255 characters).');
            } else {
                $clean['name'] = $values['name'];
            }
        }

        if (array_key_exists('price', $values)) {
            if ($values['price'] === '') {
                $problem('price', 'is required but empty.');
            } elseif (! preg_match('/^\d{1,8}(\.\d{1,2})?$/', $values['price'])) {
                $problem('price', 'must be a plain amount such as 19.99 (no currency sign, at most 2 decimals).');
            } else {
                $clean['price'] = number_format((float) $values['price'], 2, '.', '');
            }
        }

        if (($values['category'] ?? '') !== '') {
            if (mb_strlen($values['category']) > 100) {
                $problem('category', 'is too long (limit 100 characters).');
            } else {
                $clean['category'] = $values['category'];
            }
        }

        if (($values['stock'] ?? '') !== '') {
            if (! preg_match('/^\d{1,9}$/', $values['stock'])) {
                $problem('stock', 'must be a whole number of 0 or more.');
            } else {
                $clean['stock'] = (int) $values['stock'];
            }
        }

        if (($values['active'] ?? '') !== '') {
            $word = mb_strtolower($values['active']);
            if (in_array($word, self::TRUE_WORDS, true)) {
                $clean['active'] = true;
            } elseif (in_array($word, self::FALSE_WORDS, true)) {
                $clean['active'] = false;
            } else {
                $problem('active', 'must be yes/no, true/false or 1/0.');
            }
        }

        return ['clean' => $errors === [] ? $clean : [], 'errors' => $errors];
    }
}
