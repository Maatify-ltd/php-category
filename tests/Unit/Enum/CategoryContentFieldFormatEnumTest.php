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

        CategoryContentFieldFormatEnum::JSON->assertStorableValue($value);
    }

    /** @return iterable<string, array{string, string}> */
    public static function rejectedJsonProvider(): iterable
    {
        yield 'malformed' => ['{"a":', 'must contain valid JSON'];
        yield 'empty' => ['', 'must contain valid JSON'];
        yield 'too deep' => [str_repeat('[', 101) . str_repeat(']', 101), 'must not nest more than 100'];
        yield 'large number' => ['1e400', 'outside the double-precision range'];
        yield 'nested negative number' => ['{"a":[-1e400]}', 'outside the double-precision range'];
        yield 'repeated root key' => ['{"a":1e400,"a":1}', 'outside the double-precision range'];
        yield 'repeated nested key' => ['[{"b":{"a":[1E+400],"a":1}}]', 'outside the double-precision range'];
        yield 'repeated escaped key' => ['{"a":1e400,"\\u0061":1}', 'outside the double-precision range'];
        yield 'number after an escaped backslash' => ['["\\\\",1e400]', 'outside the double-precision range'];
        yield 'number after mixed escapes' => ['["\\\\\\"\\\\\\\\",1e400,""]', 'outside the double-precision range'];
        yield 'zero with a large exponent' => ['0e309', 'exponent above 308'];
        yield 'large integer' => ['1' . str_repeat('0', 309), 'outside the double-precision range'];
        yield 'large integer part' => ['1' . str_repeat('0', 400) . 'e-200', 'outside the double-precision range'];
    }

    #[DataProvider('acceptedValueProvider')]
    #[DoesNotPerformAssertions]
    public function testStorableValuesAreAccepted(CategoryContentFieldFormatEnum $format, string $value): void
    {
        $format->assertStorableValue($value);
    }

    /** @return iterable<string, array{CategoryContentFieldFormatEnum, string}> */
    public static function acceptedValueProvider(): iterable
    {
        $json = CategoryContentFieldFormatEnum::JSON;
        yield 'deepest value' => [$json, str_repeat('[', 100) . '1' . str_repeat(']', 100)];
        yield 'null' => [$json, 'null'];
        yield 'repeated key' => [$json, '{"a":1,"a":2}'];
        yield 'digits in a string' => [$json, '"1e400"'];
        yield 'digits after an escaped quote' => [$json, '["\\"1e400",1]'];
        yield 'long string with many escapes' => [$json, (string) json_encode(str_repeat('1e400"\\', 1_000_000))];
        yield 'digits in a key' => [$json, '{"1e400":1}'];
        yield 'largest number' => [$json, '[1.7976931348623157e308,-1.7976931348623157E+308]'];
        yield 'smallest exponent' => [$json, '1e-400'];
        yield 'long fraction' => [$json, '0.' . str_repeat('9', 400)];
        yield 'text' => [CategoryContentFieldFormatEnum::TEXT, '{"a":1e400,"a":'];
        yield 'html' => [CategoryContentFieldFormatEnum::HTML, '1e400'];
    }

    public function testReadingChecksOnlySyntax(): void
    {
        CategoryContentFieldFormatEnum::JSON->assertValue('{"a":10e308}');

        $this->expectException(CategoryInvalidArgumentException::class);
        CategoryContentFieldFormatEnum::JSON->assertValue('{"a":');
    }
}
