<?php

declare(strict_types=1);

namespace Maatify\Category\Common\Repository\Pdo;

/** Checks integers read from storage before they are used, because an integer cast hides malformed and oversized values. */
final class PdoStorageInteger
{
    private function __construct() {}

    /**
     * Returns the value of a non-negative integer or its canonical digit string, or null for any other value.
     *
     * No package column holds a negative number. BIGINT UNSIGNED keys can
     * exceed the PHP integer range, and a cast would silently change them.
     */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value < 0 ? null : $value;
        }
        if (!is_string($value) || !ctype_digit($value) || ($value !== '0' && $value[0] === '0')) {
            return null;
        }

        $maximum = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)) {
            return null;
        }

        return (int) $value;
    }
}
