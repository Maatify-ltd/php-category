<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Exception\CategoryContentAlreadyExistsException;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\RestoreCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\Category\Exception\CategoryNotFoundException;
use Maatify\Category\Facade\CategoryFacadeInterface;
use Maatify\Category\Factory\CategoryFactory;
use Maatify\Category\Category\Hierarchy\Command\MoveCategoryCommand;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use Maatify\Category\Tests\Integration\Support\FixedCategoryClock;
use PDO;
use Pdo\Mysql;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class CategoryLifecycleOrderingIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    /** @var list<int> */
    private array $openedConnectionIds = [];

    /** Ends extra sessions on the server so that a failed test cannot block the schema drop. */
    protected function tearDown(): void
    {
        foreach ($this->openedConnectionIds as $id) {
            try {
                $this->connection()->exec('KILL ' . $id);
            } catch (PDOException $exception) {
                // 1094 means that the session has already ended.
                if (($exception->errorInfo[1] ?? null) !== 1094) {
                    throw $exception;
                }
            }
        }
        parent::tearDown();
    }

    protected function newConnection(): PDO
    {
        $connection = parent::newConnection();
        $statement = $connection->query('SELECT CONNECTION_ID()');
        self::assertNotFalse($statement);
        $id = $statement->fetchColumn();
        self::assertIsInt($id);
        $this->openedConnectionIds[] = $id;

        return $connection;
    }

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

        $host = $this->beginHostSnapshot();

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

    #[DataProvider('unbufferedRestores')]
    public function testRestoreWorksOnAnUnbufferedConnection(string $kind, bool $positionTaken): void
    {
        $writer = $this->facade($this->connection());
        $owner = $this->createCategory($writer, 'owner');
        $first = $this->createRecord($writer, $kind, $owner, 1);
        $second = $this->createRecord($writer, $kind, $owner, 2);
        $third = $this->createRecord($writer, $kind, $owner, 3);
        $this->deleteRecord($writer, $kind, $third);
        if ($positionTaken) {
            $this->createRecord($writer, $kind, $owner, 4);
        }

        $this->restoreRecord($this->facade($this->unbufferedConnection()), $kind, $third);

        self::assertSame(
            [1, 2, $positionTaken ? 4 : 3],
            $this->recordOrders($writer, $kind, $first, $second, $third),
        );
    }

    /** @return array<string, array{string, bool}> */
    public static function unbufferedRestores(): array
    {
        $cases = [];
        foreach (self::orderedRecords() as $name => [$kind]) {
            $cases[$name . ', free position'] = [$kind, false];
            $cases[$name . ', taken position'] = [$kind, true];
        }

        return $cases;
    }

    public function testMoveWorksOnAnUnbufferedConnection(): void
    {
        $writer = $this->facade($this->connection());
        $target = $this->createCategory($writer, 'target');
        $first = $this->createCategory($writer, 'first', $target);
        $second = $this->createCategory($writer, 'second', $target);
        $moved = $this->createCategory($writer, 'moved');

        $this->facade($this->unbufferedConnection())->categories()->move(new MoveCategoryCommand($moved, $target));

        self::assertSame([1, 2, 3], $this->categoryOrders($writer, $first, $second, $moved));
    }

    #[DataProvider('orderedRecords')]
    public function testRestoreLocksTheOwnerBeforeATargetMissingFromTheHostSnapshot(string $kind): void
    {
        $writer = $this->facade($this->connection());
        $owner = $this->createCategory($writer, 'owner');
        $host = $this->beginHostSnapshot();
        $target = $this->createRecord($writer, $kind, $owner, 1);
        $this->deleteRecord($writer, $kind, $target);

        $this->assertOwnerIsLockedBeforeTheTarget($host, $kind, $owner, $target);
    }

    public function testRestoreLocksTheCurrentParentWhenTheHostSnapshotHoldsAnOlderOne(): void
    {
        $writer = $this->facade($this->connection());
        $olderParent = $this->createCategory($writer, 'older-parent');
        $currentParent = $this->createCategory($writer, 'current-parent');
        $target = $this->createCategory($writer, 'target', $olderParent);
        $host = $this->beginHostSnapshot();
        $writer->categories()->move(new MoveCategoryCommand($target, $currentParent));
        $this->deleteRecord($writer, 'category', $target);

        $this->assertOwnerIsLockedBeforeTheTarget($host, 'category', $currentParent, $target);
        self::assertSame($currentParent, $writer->consumer()->categories()->getById($target)->parentId);
    }

    public function testRestoreFindsATargetWrittenByTheHostTransaction(): void
    {
        $host = $this->beginHostSnapshot();
        $category = $this->hostFacade($host);
        $owner = $this->createCategory($category, 'owner');
        foreach (array_column(self::orderedRecords(), 0) as $kind) {
            $target = $this->createRecord($category, $kind, $owner, 1);
            $this->deleteRecord($category, $kind, $target);
            $this->restoreRecord($category, $kind, $target);
            self::assertSame([1], $this->recordOrders($category, $kind, $target));
        }
        $host->rollBack();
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
        self::assertSame($parent, $category->consumer()->categories()->getById($child)->parentId);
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

    private function hostFacade(PDO $host): CategoryFacadeInterface
    {
        return CategoryFactory::forHost($host, new FixedCategoryClock(), fn(): PDO => $this->newConnection());
    }

    private function unbufferedConnection(): PDO
    {
        $connection = $this->newConnection();
        $connection->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);

        return $connection;
    }

    private function beginHostSnapshot(): PDO
    {
        $host = $this->newConnection();
        $host->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $host->beginTransaction();
        $host->query('SELECT COUNT(*) FROM maa_category_categories');

        return $host;
    }

    /** Blocks the owner row, then proves that the waiting restore holds no lock on its target. */
    private function assertOwnerIsLockedBeforeTheTarget(PDO $host, string $kind, int $owner, int $target): void
    {
        $category = $this->hostFacade($host);
        $host->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $locker = $this->newConnection();
        $locker->beginTransaction();
        $locker->query('SELECT id FROM maa_category_categories WHERE id = ' . $owner . ' FOR UPDATE');

        try {
            try {
                $this->restoreRecord($category, $kind, $target);
                self::fail('Restore must wait for the owning Category.');
            } catch (PDOException $exception) {
                self::assertSame(1205, $exception->errorInfo[1] ?? null);
            }

            $table = match ($kind) {
                'category' => 'maa_category_categories',
                'field' => 'maa_category_category_content_fields',
                default => 'maa_category_category_image_assignments',
            };
            $probe = $this->newConnection();
            $probe->beginTransaction();
            $row = $probe->query("SELECT id FROM {$table} WHERE id = {$target} FOR UPDATE NOWAIT");
            self::assertNotFalse($row);
            self::assertSame($target, $row->fetchColumn());
            $probe->rollBack();
            $locker->rollBack();

            $this->restoreRecord($category, $kind, $target);
            $host->commit();
        } finally {
            foreach ([$locker, $host] as $connection) {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
            }
        }

        self::assertSame([1], $this->recordOrders($this->facade($this->connection()), $kind, $target));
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
            'category' => $category->consumer()->categories()->getById($id)->displayOrder,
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
