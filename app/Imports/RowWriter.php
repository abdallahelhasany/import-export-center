<?php

namespace App\Imports;

interface RowWriter
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const UNCHANGED = 'unchanged';

    /**
     * Persist one validated row, idempotently: the same row written twice must leave one record.
     *
     * @param  array<string, mixed>  $attributes
     * @return string one of the outcome constants
     */
    public function write(array $attributes): string;
}
