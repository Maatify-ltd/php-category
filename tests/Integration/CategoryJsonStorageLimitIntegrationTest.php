<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\Facade\ContentFieldApiInterface;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldValueCommand;
use Maatify\Category\Factory\CategoryFactory;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use Maatify\Category\Tests\Integration\Support\FixedCategoryClock;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class CategoryJsonStorageLimitIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    /** MySQL ER_JSON_DOCUMENT_TOO_DEEP: JSON_VALID() raises it instead of returning 0. */
    private const JSON_TOO_DEEP = 3157;

    #[DataProvider('storableValueProvider')]
    public function testEveryWriteStoresTheAcceptedValueUnchanged(string $value): void
    {
        self::assertTrue($this->databaseAcceptsJson($value));
        [$fields, $categoryId, $fieldId] = $this->storedField();

        $created = $fields->create($this->createCommand($categoryId, 'created', $value));
        self::assertSame($value, $fields->getByIdForManagement($created)->value);

        $fields->update(new UpdateCategoryContentFieldCommand($fieldId, CategoryContentFieldFormatEnum::JSON, $value));
        self::assertSame($value, $fields->getByIdForManagement($fieldId)->value);

        $fields->updateValue(new UpdateCategoryContentFieldValueCommand($fieldId, '{}'));
        $fields->updateValue(new UpdateCategoryContentFieldValueCommand($fieldId, $value));
        self::assertSame($value, $fields->getByIdForManagement($fieldId)->value);
    }

    /** @return iterable<string, array{string}> */
    public static function storableValueProvider(): iterable
    {
        yield 'nested arrays' => [str_repeat('[', 100) . '1' . str_repeat(']', 100)];
        yield 'nested objects' => [str_repeat('{"a":', 100) . '1' . str_repeat('}', 100)];
        yield 'number limits' => ['[1.7976931348623157e308, -1e308, 1e-400, 1' . str_repeat('0', 308) . ']'];
        yield 'repeated keys' => ['{"a":1,"a":2,"b":{"c":1,"\u0063":2}}'];
        yield 'digits in strings' => ['{"1e400":"1e400","b":"\\"1e400"}'];
    }

    #[DataProvider('rejectedValueProvider')]
    public function testEveryWriteRejectsWhatTheDatabaseRejectsAndKeepsTheRow(string $value): void
    {
        self::assertFalse($this->databaseAcceptsJson($value));
        [$fields, $categoryId, $fieldId] = $this->storedField();
        $before = $this->rows();

        $writes = [
            fn(): mixed => $fields->create($this->createCommand($categoryId, 'rejected', $value)),
            static function () use ($fields, $fieldId, $value): void {
                $fields->update(new UpdateCategoryContentFieldCommand($fieldId, CategoryContentFieldFormatEnum::JSON, $value));
            },
            static function () use ($fields, $fieldId, $value): void {
                $fields->updateValue(new UpdateCategoryContentFieldValueCommand($fieldId, $value));
            },
        ];
        foreach ($writes as $write) {
            try {
                $write();
                self::fail('A JSON value that MySQL rejects must fail before the write.');
            } catch (CategoryInvalidArgumentException) {
                self::assertSame($before, $this->rows());
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedValueProvider(): iterable
    {
        yield 'nested arrays' => [str_repeat('[', 101) . str_repeat(']', 101)];
        yield 'nested objects' => [str_repeat('{"a":', 101) . '1' . str_repeat('}', 101)];
        yield 'number' => ['{"a":[1e400]}'];
        yield 'negative number' => ['-1e400'];
        yield 'zero with a large exponent' => ['0e309'];
        yield 'large integer part' => ['1' . str_repeat('0', 400) . 'e-200'];
        yield 'repeated root key' => ['{"a":1e400,"a":1}'];
        yield 'repeated nested key' => ['[{"b":{"a":1e400,"a":1}}]'];
        yield 'repeated escaped key' => ['{"a":1e400,"\u0061":1}'];
    }

    public function testAStoredValueBeyondTheWriteLimitsStaysReadableAndReplaceable(): void
    {
        [$fields, , $fieldId] = $this->storedField();
        $statement = $this->connection()->prepare('UPDATE maa_category_category_content_fields SET value = ? WHERE id = ?');
        $statement->execute(['{"a":0.001e311}', $fieldId]);

        self::assertSame('{"a":0.001e311}', $fields->getByIdForManagement($fieldId)->value);
        $fields->updateValue(new UpdateCategoryContentFieldValueCommand($fieldId, '{"a":1}'));
        self::assertSame('{"a":1}', $fields->getByIdForManagement($fieldId)->value);
    }

    public function testTextAndHtmlKeepValuesThatAreNotJson(): void
    {
        [$fields, , $fieldId] = $this->storedField();
        foreach ([CategoryContentFieldFormatEnum::TEXT, CategoryContentFieldFormatEnum::HTML] as $format) {
            $fields->update(new UpdateCategoryContentFieldCommand($fieldId, $format, '{"a":1e400,"a":'));
            $fields->updateValue(new UpdateCategoryContentFieldValueCommand($fieldId, '1e400'));
            self::assertSame('1e400', $fields->getByIdForManagement($fieldId)->value);
        }
    }

    /** Asks MySQL about the value itself. Any failure other than its depth diagnostic propagates. */
    private function databaseAcceptsJson(string $value): bool
    {
        $statement = $this->connection()->prepare('SELECT JSON_VALID(?)');
        try {
            $statement->execute([$value]);
            $valid = $statement->fetchColumn();
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) !== self::JSON_TOO_DEEP) {
                throw $exception;
            }

            return false;
        }

        self::assertContains($valid, [0, 1, '0', '1']);

        return (int) $valid === 1;
    }

    /** @return array{ContentFieldApiInterface, int, int} */
    private function storedField(): array
    {
        $category = CategoryFactory::create($this->connection(), new FixedCategoryClock());
        $categoryId = $category->categories()->create(new CreateCategoryCommand('json'));
        $fields = $category->contentFields();

        return [$fields, $categoryId, $fields->create($this->createCommand($categoryId, 'stored', '{"stored":true}'))];
    }

    private function createCommand(int $categoryId, string $key, string $value): CreateCategoryContentFieldCommand
    {
        return new CreateCategoryContentFieldCommand(
            $categoryId,
            $key,
            null,
            null,
            CategoryContentFieldFormatEnum::JSON,
            $value,
        );
    }

    /** @return array<mixed> */
    private function rows(): array
    {
        $statement = $this->connection()->query('SELECT * FROM maa_category_category_content_fields ORDER BY id');
        self::assertNotFalse($statement);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }
}
