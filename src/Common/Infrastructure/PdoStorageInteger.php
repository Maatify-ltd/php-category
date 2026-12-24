<?php

declare(strict_types=1);

namespace Maatify\Category\Common\Infrastructure;

/** Checks integers read from storage before they are used, because an integer cast hides malformed and oversized values. */
final class PdoStorageInteger
{
    private function __construct() {}

    /**
     * Returns the value of an integer or digit string, or null for any other value.
     *
     * No package column holds a negative number. BIGINT UNSIGNED keys can
     * exceed the PHP integer range, and a cast would silently change them.
     */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value < 0 ? null : $value;
        }
        if (!is_string($value) || !ctype_digit($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }
}
