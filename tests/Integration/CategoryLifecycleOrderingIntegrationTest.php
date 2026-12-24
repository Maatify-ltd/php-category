<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Exception\CategoryContentAlreadyExistsException;
use Maatify\Category\ContentField\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\RestoreCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\Exception\CategoryNotFoundException;
use Maatify\Category\Facade\Contract\CategoryFacadeInterface;
use Maatify\Category\Factory\CategoryFactory;
use Maatify\Category\Hierarchy\Command\MoveCategoryCommand;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use Maatify\Category\Tests\Integration\Support\FixedCategoryClock;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

final class CategoryLifecycleOrderingIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    public function testMoveToAnotherParentTakesTheLastPositionAndKeepsReorderingEffective(): void
    {
        $category = $this->facade($this->connection());
        $source = $this->createCategory($category, 'source');
        $target = $this->createCategory($category, 'target');
        $moved = $this->createCategory($category, 'moved', $source);
        $first = $this->createCategory($category, 'first', $target);
        $second = $this->createCategory($category, 'second', $target);

        $category->categories()->move(new MoveCategoryCommand($moved, $target));
        self::assertSame([1, 2, 3], $this->categoryOrders($category, $first, $second, $moved));

        $category->categories()->updateDisplayOrder(new UpdateCategoryDisplayOrderCommand($moved, 1));
        self::assertSame([2, 3, 1], $this->categoryOrders($category, $first, $second, $moved));
    }

    public function testMoveToRootTakesTheLastRootPosition(): void
    {
        $category = $this->facade($this->connection());
        $root = $this->createCategory($category, 'root');
        $child = $this->createCategory($category, 'child', $root);

        $category->categories()->move(new MoveCategoryCommand($child, null));

        self::assertSame([1, 2], $this->categoryOrders($category, $root, $child));
    }

    public function testMoveToTheCurrentParentKeepsThePosition(): void
    {
        $category = $this->facade($this->connection());
        $parent = $this->createCategory($category, 'parent');
        $first = $this->createCategory($category, 'first', $parent);
        $second = $this->createCategory($category, 'second', $parent);

        $category->categories()->move(new MoveCategoryCommand($first, $parent));

        self::assertSame([1, 2], $this->categoryOrders($category, $first, $second));
    }

    #[DataProvider('orderedRecords')]
    public function testRestoreReturnsToAFreePosition(string $kind): void
    {
        $category = $this->facade($this->connection());
        $owner = $this->createCategory($category, 'owner');
        $first = $this->createRecord($category, $kind, $owner, 1);
        $second = $this->createRecord($category, $kind, $owner, 2);
        $third = $this->createRecord($category, $kind, $owner, 3);

        $this->deleteRecord($category, $kind, $second);
        $this->restoreRecord($category, $kind, $second);

        self::assertSame([1, 2, 3], $this->recordOrders($category, $kind, $first, $second, $third));
    }

    #[DataProvider('orderedRecords')]
    public function testRestoreAppendsWhenThePositionWasTaken(string $kind): void
    {
        $category = $this->facade($this->connection());
        $owner = $this->createCategory($category, 'owner');
        $first = $this->createRecord($category, $kind, $owner, 1);
        $second = $this->createRecord($category, $kind, $owner, 2);

        $this->deleteRecord($category, $kind, $second);
        $replacement = $this->createRecord($category, $kind, $owner, 3);
        $this->restoreRecord($category, $kind, $second);

        self::assertSame([1, 3, 2], $this->recordOrders($category, $kind, $first, $second, $replacement));
    }

    #[DataProvider('orderedRecords')]
    public function testRestoreSeesAPositionTakenAfterTheHostSnapshot(string $kind): void
    {
        $writer = $this->facade($this->connection());
        $owner = $this->createCategory($writer, 'owner');
        $first = $this->createRecord($writer, $kind, $owner, 1);
        $second = $this->createRecord($writer, $kind, $owner, 2);
        $this->deleteRecord($writer, $kind, $second);

        $host = $this->newConnection();
        $host->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $host->beginTransaction();
        $host->query('SELECT COUNT(*) FROM maa_category_categories');

        try {
            $replacement = $this->createRecord($writer, $kind, $owner, 3);
            $this->restoreRecord($this->facade($host), $kind, $second);
            self::assertTrue($host->inTransaction());
            $host->commit();
        } finally {
            if ($host->inTransaction()) {
                $host->rollBack();
            }
        }

        self::assertSame([1, 3, 2], $this->recordOrders($writer, $kind, $first, $second, $replacement));
    }

    /** @return array<string, array{string}> */
    public static function orderedRecords(): array
    {
        return ['category' => ['category'], 'content field' => ['field'], 'image assignment' => ['image']];
    }

    public function testRestoreOfARootCategoryAppendsWhenItsPositionWasTaken(): void
    {
        $category = $this->facade($this->connection());
        $first = $this->createCategory($category, 'first');
        $second = $this->createCategory($category, 'second');
        $category->categories()->softDelete(new SoftDeleteCategoryCommand($second));
        $replacement = $this->createCategory($category, 'replacement');

        $category->categories()->restore(new RestoreCategoryCommand($second));

        self::assertSame([1, 3, 2], $this->categoryOrders($category, $first, $second, $replacement));
    }

    public function testRestoreUnderADeletedParentIsRejectedUntilTheParentIsRestored(): void
    {
        $category = $this->facade($this->connection());
        $categories = $category->categories();
        $parent = $this->createCategory($category, 'parent');
        $child = $this->createCategory($category, 'child', $parent);
        $categories->softDelete(new SoftDeleteCategoryCommand($child));
        $categories->softDelete(new SoftDeleteCategoryCommand($parent));

        try {
            $categories->restore(new RestoreCategoryCommand($child));
            self::fail('A Category must not be restored under a deleted parent.');
        } catch (CategoryNotFoundException) {
            self::assertFalse($this->connection()->inTransaction());
        }

        $categories->restore(new RestoreCategoryCommand($parent));
        $categories->restore(new RestoreCategoryCommand($child));
        self::assertSame($parent, $categories->getById($child)->parentId);
    }

    public function testZeroWeightContentLanguageStaysDistinctFromUnlocalizedContent(): void
    {
        $category = $this->facade($this->connection());
        $contents = $category->contents();
        $owner = $this->createCategory($category, 'owner');
        $unlocalized = $contents->create(new CreateCategoryContentCommand($owner, null, 'Unlocalized', null));

        $localized = $contents->create(new CreateCategoryContentCommand($owner, "\u{200D}", 'Zero weight', null));

        self::assertNull($contents->getByIdForManagement($unlocalized)->languageCode);
        self::assertSame("\u{200D}", $contents->getByIdForManagement($localized)->languageCode);
    }

    #[DataProvider('equivalentLanguages')]
    public function testContentLanguageIdentityKeepsCollationEquality(?string $first, ?string $second): void
    {
        $category = $this->facade($this->connection());
        $owner = $this->createCategory($category, 'owner');
        $category->contents()->create(new CreateCategoryContentCommand($owner, $first, 'First', null));

        $this->expectException(CategoryContentAlreadyExistsException::class);
        $category->contents()->create(new CreateCategoryContentCommand($owner, $second, 'Second', null));
    }

    /** @return array<string, array{?string, ?string}> */
    public static function equivalentLanguages(): array
    {
        return [
            'unlocalized' => [null, null],
            'letter case' => ['en-US', 'EN-us'],
            'trailing space' => ['en', 'en '],
        ];
    }

    private function facade(PDO $pdo): CategoryFacadeInterface
    {
        return CategoryFactory::create($pdo, new FixedCategoryClock());
    }

    private function createCategory(CategoryFacadeInterface $category, string $code, ?int $parentId = null): int
    {
        return $category->categories()->create(new CreateCategoryCommand($code, $parentId));
    }

    private function createRecord(CategoryFacadeInterface $category, string $kind, int $owner, int $number): int
    {
        return match ($kind) {
            'category' => $this->createCategory($category, 'record-' . $number, $owner),
            'field' => $category->contentFields()->create(new CreateCategoryContentFieldCommand(
                $owner,
                'field-' . $number,
                'en',
                null,
                CategoryContentFieldFormatEnum::TEXT,
                'value',
            )),
            default => $category->images()->assign(new CreateCategoryImageAssignmentCommand(
                $owner,
                900 + $number,
                new CategoryImageAssignmentScopeDTO('en'),
            )),
        };
    }

    private function deleteRecord(CategoryFacadeInterface $category, string $kind, int $id): void
    {
        match ($kind) {
            'category' => $category->categories()->softDelete(new SoftDeleteCategoryCommand($id)),
            'field' => $category->contentFields()->softDelete(new SoftDeleteCategoryContentFieldCommand($id)),
            default => $category->images()->remove(new SoftDeleteCategoryImageAssignmentCommand($id)),
        };
    }

    private function restoreRecord(CategoryFacadeInterface $category, string $kind, int $id): void
    {
        match ($kind) {
            'category' => $category->categories()->restore(new RestoreCategoryCommand($id)),
            'field' => $category->contentFields()->restore(new RestoreCategoryContentFieldCommand($id)),
            default => $category->images()->restore(new RestoreCategoryImageAssignmentCommand($id)),
        };
    }

    /** @return list<int> */
    private function recordOrders(CategoryFacadeInterface $category, string $kind, int ...$ids): array
    {
        return array_values(array_map(static fn(int $id): int => match ($kind) {
            'category' => $category->categories()->getById($id)->displayOrder,
            'field' => $category->contentFields()->getByIdForManagement($id)->displayOrder,
            default => $category->images()->getByIdForManagement($id)->displayOrder,
        }, $ids));
    }

    /** @return list<int> */
    private function categoryOrders(CategoryFacadeInterface $category, int ...$ids): array
    {
        return $this->recordOrders($category, 'category', ...$ids);
    }
}
