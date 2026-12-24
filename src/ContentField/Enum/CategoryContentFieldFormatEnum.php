<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Enum;

use JsonException;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;

/** Storage format of a Host-defined Category Content Field value. */
enum CategoryContentFieldFormatEnum: string
{
    case TEXT = 'text';
    case HTML = 'html';
    case JSON = 'json';

    /** Deepest nesting of arrays and objects that MySQL accepts in a JSON document. */
    private const JSON_MAX_NESTING = 100;

    /** Largest exponent that MySQL accepts for any significand, including zero. */
    private const JSON_MAX_EXPONENT = 308;

    /**
     * Finds the numbers that can exceed a limit: those with an exponent or at least 309
     * consecutive digits. Strings, without their escaped quotes, are skipped. Group 1 is the integer part and group 2
     * the exponent.
     */
    private const JSON_LARGE_NUMBER = '~"[^"]*+"(*SKIP)(*FAIL)'
        . '|(?<![\d.])(?=\d{309}|[\d.]++[eE])(\d++)(?:\.\d++)?+(?:[eE]([+-]?+\d++))?+~';

    /**
     * Checks JSON syntax when the format is JSON. Text and HTML are accepted as supplied.
     * Stored values are read with this check; assertStorableValue() adds the write limits.
     *
     * @throws CategoryInvalidArgumentException When a JSON value cannot be decoded.
     */
    public function assertValue(string $value): void
    {
        if ($this !== self::JSON) {
            return;
        }

        try {
            json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw CategoryInvalidArgumentException::invalidJsonValue($exception);
        }
    }

    /**
     * Checks a value before it is written. JSON must have valid syntax, nest at most 100
     * arrays and objects, and contain only numbers that every supported MySQL accepts: the
     * number and its integer part fit the double-precision range, and the exponent is at
     * most 308. Numbers of repeated object keys are checked too. The value is not changed.
     *
     * @throws CategoryInvalidArgumentException When a JSON value is malformed or exceeds a limit.
     */
    public function assertStorableValue(string $value): void
    {
        if ($this !== self::JSON) {
            return;
        }

        try {
            json_decode($value, true, self::JSON_MAX_NESTING + 1, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw $exception->getCode() === JSON_ERROR_DEPTH
                ? CategoryInvalidArgumentException::jsonValueTooDeep(self::JSON_MAX_NESTING, $exception)
                : CategoryInvalidArgumentException::invalidJsonValue($exception);
        }

        // The source text is read because decoding keeps only the last value of a repeated key.
        $source = str_replace(['\\\\', '\\"'], '', $value);
        if (preg_match_all(self::JSON_LARGE_NUMBER, $source, $numbers, PREG_SET_ORDER) === false) {
            throw CategoryInvalidArgumentException::invalidJsonValue();
        }
        foreach ($numbers as $number) {
            if (is_infinite((float) $number[0])
                || is_infinite((float) $number[1])
                || (float) ($number[2] ?? '0') > self::JSON_MAX_EXPONENT) {
                throw CategoryInvalidArgumentException::jsonNumberOutOfRange(self::JSON_MAX_EXPONENT);
            }
        }
    }
}
