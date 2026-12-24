<?php

declare(strict_types=1);

namespace Maatify\Category\Common\DTO;

use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;

/**
 * Normalized positive Category-domain identity.
 *
 * The string form is accepted for boundary inputs so canonical validation can
 * reject signs, whitespace, leading zeroes, decimal notation, and overflow
 * before an integer cast occurs. Raw identity parameters are declared mixed
 * because a caller without strict types would otherwise have booleans and
 * floats coerced to an identity before this validation runs.
 */
final readonly class CategoryIdDTO implements \JsonSerializable
{
    public int $value;

    /**
     * Normalizes a positive identity within PHP integer range. The field label identifies validation failures.
     *
     * @param int|string $value
     */
    public function __construct(mixed $value, string $field = 'id')
    {
        $this->value = self::normalize($value, $field);
    }

    private static function normalize(mixed $value, string $field): int
    {
        if (is_int($value)) {
            if ($value < 1) {
                throw CategoryInvalidArgumentException::invalidId($field);
            }

            return $value;
        }

        if (!is_string($value) || preg_match('/^[1-9][0-9]*\\z/D', $value) !== 1) {
            throw CategoryInvalidArgumentException::invalidId($field);
        }

        $maximum = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)) {
            throw CategoryInvalidArgumentException::invalidId($field);
        }

        return (int) $value;
    }

    /** @return array{value: int} */
    public function jsonSerialize(): mixed
    {
        return ['value' => $this->value];
    }
}
