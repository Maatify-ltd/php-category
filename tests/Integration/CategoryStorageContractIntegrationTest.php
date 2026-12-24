<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Ordering\Command\UpdateCategoryContentFieldDisplayOrderCommand;
use Maatify\Category\Facade\CategoryFacadeInterface;
use Maatify\Category\Factory\CategoryFactory;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Ordering\Command\UpdateCategoryImageAssignmentDisplayOrderCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\CreateCategoryImageRoleCommand;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use Maatify\Category\Tests\Integration\Support\FixedCategoryClock;
use PHPUnit\Framework\Attributes\DataProvider;

/** Storage values that the package cannot represent must fail instead of becoming another value. */
final class CategoryStorageContractIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    /** One more than the largest PHP integer, and valid for BIGINT UNSIGNED. */
    private const string UNREPRESENTABLE_ID = '9223372036854775808';

    #[DataProvider('tableProvider')]
    public function testCreateRejectsAndRollsBackAnUnrepresentableGeneratedIdentity(string $table): void
    {
        $category = $this->facade();
        $owner = $table === 'maa_category_categories'
            ? 1
            : $category->categories()->create(new CreateCategoryCommand('owner'));
        $this->connection()->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = " . self::UNREPRESENTABLE_ID);

        try {
            match ($table) {
                'maa_category_categories' => $category->categories()->create(new CreateCategoryCommand('created')),
                'maa_category_category_contents' => $category->contents()->create(
                    new CreateCategoryContentCommand($owner, null, 'Name', null),
                ),
                'maa_category_category_content_fields' => $category->contentFields()->create(
                    new CreateCategoryContentFieldCommand(
                        $owner,
                        'key',
                        null,
                        null,
                        CategoryContentFieldFormatEnum::TEXT,
                        'value',
                    ),
                ),
                'maa_category_category_image_roles' => $category->imageRoles()->create(
                    new CreateCategoryImageRoleCommand('role'),
                ),
                'maa_category_category_image_assignments' => $category->images()->assign(
                    new CreateCategoryImageAssignmentCommand($owner, 1),
                ),
                default => self::fail('Unknown table.'),
            };
            self::fail('An unrepresentable identity was returned.');
        } catch (CategoryPersistenceException) {
            self::assertSame(0, $this->countRows($table, '`id` >= ' . self::UNREPRESENTABLE_ID));
        }
    }

    /** @return array<string, array{string}> */
    public static function tableProvider(): array
    {
        return [
            'Category' => ['maa_category_categories'],
            'Content' => ['maa_category_category_contents'],
            'Content Field' => ['maa_category_category_content_fields'],
            'Image Role' => ['maa_category_category_image_roles'],
            'Image Assignment' => ['maa_category_category_image_assignments'],
        ];
    }

    public function testReadsRejectAnUnrepresentableParentIdentity(): void
    {
        $category = $this->facade();
        $child = $this->categoryUnderUnrepresentableParent($category);

        foreach ([
            static fn(): mixed => $category->consumer()->categories()->getById($child),
            static fn(): mixed => $category->categories()->getByIdForManagement($child),
            static fn(): mixed => $category->categories()->getByCode('child'),
        ] as $read) {
            $this->assertPersistenceFailure('parent_id', $read);
        }
    }

    public function testVisibleReadRejectsAnUnrepresentableIdentity(): void
    {
        $category = $this->facade();
        $this->categoryUnderUnrepresentableParent($category);

        $this->assertPersistenceFailure(
            'id',
            static fn(): mixed => $category->consumer()->categories()->listRootCategories(),
        );
    }

    public function testMutationsRejectAnUnrepresentableParentIdentity(): void
    {
        $category = $this->facade();
        $child = $this->categoryUnderUnrepresentableParent($category);

        $this->assertPersistenceFailure(
            'parent_id',
            static function () use ($category, $child): void {
                $category->categories()->updateDisplayOrder(new UpdateCategoryDisplayOrderCommand($child, 1));
            },
        );
        $this->connection()->exec("UPDATE `maa_category_categories` SET `deleted_at` = NOW() WHERE `id` = {$child}");
        $this->assertPersistenceFailure(
            'parent_id',
            static function () use ($category, $child): void {
                $category->categories()->restore(new RestoreCategoryCommand($child));
            },
        );
    }

    #[DataProvider('orderedTableProvider')]
    public function testReorderReportsAnIgnoredWriteInsteadOfAMissingRow(string $table): void
    {
        $category = $this->facade();
        $owner = $category->categories()->create(new CreateCategoryCommand('owner'));
        [$first, $second] = [$this->createOrdered($category, $table, $owner, 1), $this->createOrdered($category, $table, $owner, 2)];
        // MySQL reports no changed row when a trigger keeps the stored values.
        $this->connection()->exec(
            "CREATE TRIGGER `keep_position` BEFORE UPDATE ON `{$table}` FOR EACH ROW "
            . "BEGIN IF NEW.`id` = {$second} THEN "
            . 'SET NEW.`display_order` = OLD.`display_order`, NEW.`updated_at` = OLD.`updated_at`; END IF; END',
        );

        try {
            match ($table) {
                'maa_category_categories' => $category->categories()->updateDisplayOrder(
                    new UpdateCategoryDisplayOrderCommand($second, 1),
                ),
                'maa_category_category_content_fields' => $category->contentFields()->updateDisplayOrder(
                    new UpdateCategoryContentFieldDisplayOrderCommand($second, 1),
                ),
                default => $category->images()->reorder(
                    new UpdateCategoryImageAssignmentDisplayOrderCommand($second, 1),
                ),
            };
            self::fail('The ignored write was reported as success.');
        } catch (CategoryPersistenceException) {
            self::assertSame(1, $this->countRows($table, "`id` = {$first} AND `display_order` = 1"));
            self::assertSame(1, $this->countRows($table, "`id` = {$second} AND `display_order` = 2"));
        } finally {
            $this->connection()->exec('DROP TRIGGER `keep_position`');
        }
    }

    /** @return array<string, array{string}> */
    public static function orderedTableProvider(): array
    {
        $tables = self::tableProvider();

        return [
            'Category' => $tables['Category'],
            'Content Field' => $tables['Content Field'],
            'Image Assignment' => $tables['Image Assignment'],
        ];
    }

    private function facade(): CategoryFacadeInterface
    {
        return CategoryFactory::create($this->connection(), new FixedCategoryClock());
    }

    /** Stores a parent that MySQL accepts and PHP cannot represent, and returns its child. */
    private function categoryUnderUnrepresentableParent(CategoryFacadeInterface $category): int
    {
        $child = $category->categories()->create(new CreateCategoryCommand('child'));
        $this->connection()->exec(
            'INSERT INTO `maa_category_categories` (`id`, `code`, `status`, `display_order`, `created_at`, `updated_at`) '
            . 'VALUES (' . self::UNREPRESENTABLE_ID . ", 'parent', 'active', 2, NOW(), NOW())",
        );
        $this->connection()->exec(
            'UPDATE `maa_category_categories` SET `parent_id` = ' . self::UNREPRESENTABLE_ID . " WHERE `id` = {$child}",
        );

        return $child;
    }

    private function createOrdered(CategoryFacadeInterface $category, string $table, int $owner, int $number): int
    {
        return match ($table) {
            'maa_category_categories' => $category->categories()->create(
                new CreateCategoryCommand('ordered-' . $number, $owner),
            ),
            'maa_category_category_content_fields' => $category->contentFields()->create(
                new CreateCategoryContentFieldCommand(
                    $owner,
                    'ordered-' . $number,
                    null,
                    null,
                    CategoryContentFieldFormatEnum::TEXT,
                    'value',
                ),
            ),
            default => $category->images()->assign(new CreateCategoryImageAssignmentCommand($owner, $number)),
        };
    }

    /** @param callable(): mixed $operation */
    private function assertPersistenceFailure(string $column, callable $operation): void
    {
        try {
            $operation();
        } catch (CategoryPersistenceException $exception) {
            self::assertStringContainsString('"' . $column . '"', $exception->getMessage());

            return;
        }
        self::fail(sprintf('An invalid "%s" value was accepted.', $column));
    }

    private function countRows(string $table, string $condition): int
    {
        $statement = $this->connection()->query("SELECT COUNT(*) FROM `{$table}` WHERE {$condition}");
        self::assertNotFalse($statement);
        $count = $statement->fetchColumn();
        self::assertIsInt($count);

        return $count;
    }
}
