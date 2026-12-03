<?php

namespace App\Support;

final class SqlSearch
{
    /**
     * Escape SQL LIKE/ILIKE wildcards (backslash, percent, underscore) so user input matches literally.
     */
    public static function escapeLike(string $term): string
    {
        return strtr(trim($term), [
            '\\' => '\\\\',
            '%' => '\\%',
            '_' => '\\_',
        ]);
    }

    /**
     * Build a wildcard-safe contains pattern for PostgreSQL ILIKE queries.
     */
    public static function containsPattern(string $term): string
    {
        return '%'.self::escapeLike($term).'%';
    }
}
