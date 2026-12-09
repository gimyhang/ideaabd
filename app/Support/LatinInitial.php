<?php

namespace App\Support;

/**
 * "Starts with an English letter" as plain SQL that runs on MySQL 5.7/8,
 * MariaDB and SQLite alike. REGEXP is avoided on purpose: with a bound
 * pattern some MySQL 8 builds throw "utf8mb4 … cannot be used in conjunction
 * with binary", and SQLite has no REGEXP function.
 */
final class LatinInitial
{
    public static function sql(string $column): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $column)) {
            throw new \InvalidArgumentException("Bad column name: {$column}");
        }

        return "UPPER(SUBSTR(TRIM({$column}), 1, 1)) BETWEEN 'A' AND 'Z'";
    }
}
