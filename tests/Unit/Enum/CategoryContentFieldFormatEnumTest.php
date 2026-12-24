<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Enum;

use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class CategoryContentFieldFormatEnumTest extends TestCase
{
    #[DataProvider('rejectedJsonProvider')]
    public function testJsonRejectsEachUnstorableValueWithItsOwnReason(string $value, string $reason): void
    {
        $this->expectException(CategoryInvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        CategoryContentFieldFormatEnum::JSON->assertValue($value);
    }

    /** @return iterable<string, array{string, string}> */
    public static function rejectedJsonProvider(): iterable
    {
        yield 'malformed' => ['{"a":', 'must contain valid JSON'];
        yield 'empty' => ['', 'must contain valid JSON'];
        yield 'too deep' => [str_repeat('[', 101) . str_repeat(']', 101), 'must not nest more than 100'];
        yield 'large number' => ['1e400', 'outside the double-precision range'];
        yield 'nested negative number' => ['{"a":[-1e400]}', 'outside the double-precision range'];
    }

    #[DoesNotPerformAssertions]
    public function testAcceptedValuesReachTheirLimits(): void
    {
        CategoryContentFieldFormatEnum::JSON->assertValue(str_repeat('[', 100) . '1' . str_repeat(']', 100));
        CategoryContentFieldFormatEnum::JSON->assertValue('null');
        CategoryContentFieldFormatEnum::JSON->assertValue('"1e400"');
        CategoryContentFieldFormatEnum::TEXT->assertValue('{"a":');
        CategoryContentFieldFormatEnum::HTML->assertValue('1e400');
    }
}
