<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Infrastructure;

use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Common\Infrastructure\PdoReadQuerySupport;
use Maatify\Category\Common\Infrastructure\PdoStorageInteger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Covers driver values that the MySQL schema cannot produce but a cast would silently accept. */
final class PdoStorageValueTest extends TestCase
{
    #[DataProvider('integerProvider')]
    public function testParsesOnlyNonNegativeIntegersInRange(mixed $value, ?int $expected): void
    {
        self::assertSame($expected, PdoStorageInteger::parse($value));
    }

    /** @return iterable<string, array{mixed, ?int}> */
    public static function integerProvider(): iterable
    {
        yield 'integer' => [7, 7];
        yield 'zero' => [0, 0];
        yield 'digit string' => ['7', 7];
        yield 'zero string' => ['0', 0];
        yield 'largest integer' => [(string) PHP_INT_MAX, PHP_INT_MAX];
        yield 'negative integer' => [-1, null];
        yield 'negative string' => ['-1', null];
        yield 'oversized string' => ['9223372036854775808', null];
        yield 'longer than the largest integer' => ['10000000000000000000', null];
        yield 'empty string' => ['', null];
        yield 'trailing text' => ['7abc', null];
        yield 'whitespace' => [' 7', null];
        yield 'leading zero' => ['07', null];
        yield 'double zero' => ['00', null];
        yield 'decimal' => ['7.0', null];
        yield 'float' => [7.0, null];
        yield 'false' => [false, null];
        yield 'true' => [true, null];
        yield 'null' => [null, null];
    }

    #[DataProvider('malformedColumnProvider')]
    public function testHydrationReportsTheColumnThatHoldsAnInvalidInteger(mixed $value, string $message): void
    {
        $support = new readonly class extends PdoReadQuerySupport {
            /** @param array<string, mixed> $row */
            public function required(array $row): int
            {
                return $this->integerValue($row, 'display_order');
            }

            /** @param array<string, mixed> $row */
            public function nullable(array $row): ?int
            {
                return $this->nullableIntegerValue($row, 'display_order');
            }
        };
        self::assertSame(3, $support->required(['display_order' => '3']));
        self::assertNull($support->nullable(['display_order' => null]));

        foreach ([$support->required(...), $support->nullable(...)] as $read) {
            try {
                $read(['display_order' => $value]);
            } catch (CategoryPersistenceException $exception) {
                self::assertSame($message, $exception->getMessage());

                continue;
            }
            self::fail('A malformed integer was hydrated.');
        }
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function malformedColumnProvider(): iterable
    {
        $invalidValue = 'Category storage column "display_order" contains an invalid value.';
        yield 'text' => ['abc', $invalidValue];
        yield 'partly numeric' => ['3abc', $invalidValue];
        yield 'oversized' => ['9223372036854775808', $invalidValue];
        yield 'float' => [3.5, 'Category storage column "display_order" has an unexpected type.'];
    }
}
