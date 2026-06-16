<?php
declare(strict_types=1);

/**
 * Format a database datetime/timestamp for UK display.
 * Output example: 16/06/2026 19:30:05
 */
function format_uk_datetime(null|string $value): string
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00 00:00:00') {
        return '';
    }

    try {
        // Database timestamps are stored as MySQL DATETIME/TIMESTAMP strings.
        $dt = new DateTime($value);
        return $dt->format('d/m/Y H:i:s');
    } catch (Throwable $e) {
        return $value;
    }
}

/**
 * Format a date-only value for UK display.
 * Output example: 16/06/2026
 */
function format_uk_date(null|string $value): string
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') {
        return '';
    }

    try {
        $dt = new DateTime($value);
        return $dt->format('d/m/Y');
    } catch (Throwable $e) {
        return $value;
    }
}
