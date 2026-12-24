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

    /**
     * Checks that a JSON value has valid syntax and fits the limits of MySQL: at most 100
     * nested arrays and objects, and numbers within the double-precision range. Text and
     * HTML are stored as supplied.
     *
     * @throws CategoryInvalidArgumentException When a JSON value is malformed or exceeds a limit.
     */
    public function assertValue(string $value): void
    {
        if ($this !== self::JSON) {
            return;
        }

        try {
            $decoded = json_decode($value, true, self::JSON_MAX_NESTING + 1, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw $exception->getCode() === JSON_ERROR_DEPTH
                ? CategoryInvalidArgumentException::jsonValueTooDeep(self::JSON_MAX_NESTING, $exception)
                : CategoryInvalidArgumentException::invalidJsonValue($exception);
        }

        $values = [$decoded];
        array_walk_recursive($values, static function (mixed $item): void {
            if (is_float($item) && is_infinite($item)) {
                throw CategoryInvalidArgumentException::jsonNumberOutOfRange();
            }
        });
    }
}
