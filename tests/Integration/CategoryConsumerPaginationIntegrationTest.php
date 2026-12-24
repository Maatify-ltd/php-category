<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\UpdateCategoryStatusCommand;
use Maatify\Category\Category\Lifecycle\Enum\CategoryStatusEnum;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\SoftDeleteCategoryContentCommand;
use Maatify\Category\Content\Query\DTO\CategoryContentDTO;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\SoftDeleteCategoryContentFieldCommand;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;
use Maatify\Category\Facade\CategoryFacadeInterface;
use Maatify\Category\Factory\CategoryFactory;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentDTO;
use Maatify\Category\ImageRole\Lifecycle\Command\CreateCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\SoftDeleteCategoryImageRoleCommand;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use Maatify\Category\Tests\Integration\Support\FixedCategoryClock;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;

final class CategoryConsumerPaginationIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    public function testEveryVisibleRootAndChildIsReachableBeyondTheListLimit(): void
    {
        $category = $this->category();
        $roots = [];
        for ($number = 1; $number <= 105; ++$number) {
            $roots[] = $category->categories()->create(new CreateCategoryCommand('root-' . $number));
        }
        $children = [];
        for ($number = 1; $number <= 103; ++$number) {
            $children[] = $category->categories()->create(new CreateCategoryCommand('child-' . $number, $roots[0]));
        }
        $inactive = $category->categories()->create(new CreateCategoryCommand('inactive'));
        $deleted = $category->categories()->create(new CreateCategoryCommand('deleted'));
        $category->categories()->updateStatus(new UpdateCategoryStatusCommand($inactive, CategoryStatusEnum::INACTIVE));
        $category->categories()->softDelete(new SoftDeleteCategoryCommand($deleted));
        $reads = $category->consumer()->categories();

        self::assertCount(100, $reads->listRootCategories());
        self::assertSame($roots, $this->allIds(
            fn(PageRequest $request): array => $this->page($reads->paginateRootCategories($request)),
            105,
        ));
        self::assertSame($children, $this->allIds(
            fn(PageRequest $request): array => $this->page($reads->paginateChildren($roots[0], $request)),
            103,
        ));
    }

    public function testRequestsAreBoundedAndSortedByConsumerKeysOnly(): void
    {
        $category = $this->category();
        $ids = [];
        foreach (['z', 'a', 'm'] as $code) {
            $ids[] = $category->categories()->create(new CreateCategoryCommand($code));
        }
        $reads = $category->consumer()->categories();

        $default = $reads->paginateRootCategories(new PageRequest());
        self::assertSame([1, 20, 'display_order'], [$default->page, $default->perPage, $default->sortBy]);
        self::assertSame($ids, $this->page($default)['ids']);

        $unknown = $reads->paginateRootCategories(new PageRequest(perPage: 1000, sortBy: 'code'));
        self::assertSame([100, 'display_order'], [$unknown->perPage, $unknown->sortBy]);
        self::assertSame($ids, $this->page($unknown)['ids']);

        $reversed = $reads->paginateRootCategories(new PageRequest(sortBy: 'id', sortDirection: 'desc'));
        self::assertSame(['id', SortDirectionEnum::Desc], [$reversed->sortBy, $reversed->sortDirection]);
        self::assertSame(array_reverse($ids), $this->page($reversed)['ids']);

        $beyond = $reads->paginateRootCategories(new PageRequest(page: 9, perPage: 2));
        self::assertSame([1, true], [$beyond->page, $beyond->hasNext]);
    }

    public function testPagesAndTotalsKeepTheVisibilityAndExactScopeRules(): void
    {
        $category = $this->category();
        $root = $category->categories()->create(new CreateCategoryCommand('root'));
        $child = $category->categories()->create(new CreateCategoryCommand('child', $root));
        $leaf = $category->categories()->create(new CreateCategoryCommand('leaf', $child));

        $contents = [];
        foreach ([null, 'ar-EG', 'en-US', 'fr-FR'] as $language) {
            $contents[] = $category->contents()->create(new CreateCategoryContentCommand($child, $language, 'Name', null));
        }
        $category->contents()->softDelete(new SoftDeleteCategoryContentCommand(array_pop($contents)));

        $fields = [];
        foreach (['one', 'two', 'three', 'gone'] as $key) {
            $fields[] = $category->contentFields()->create($this->field($child, $key, 'en-US'));
        }
        $category->contentFields()->softDelete(new SoftDeleteCategoryContentFieldCommand(array_pop($fields)));
        $category->contentFields()->create($this->field($child, 'other-scope', null));

        $role = $category->imageRoles()->create(new CreateCategoryImageRoleCommand('gallery'));
        $imageScope = new CategoryImageAssignmentScopeDTO('en-US', null, $role);
        $images = [];
        foreach ([701, 702, 703] as $asset) {
            $images[] = $category->images()->assign(
                new CreateCategoryImageAssignmentCommand($child, $asset, $imageScope),
            );
        }
        $category->images()->assign(new CreateCategoryImageAssignmentCommand($child, 704, new CategoryImageAssignmentScopeDTO('en-US')));

        $consumer = $category->consumer();
        $fieldScope = new CategoryContentFieldScopeDTO('en-US');
        $reads = [
            'children' => [[$leaf], fn(PageRequest $request): array => $this->page($consumer->categories()->paginateChildren($child, $request))],
            'contents' => [$contents, fn(PageRequest $request): array => $this->page($consumer->contents()->paginateVisibleForCategory($child, $request))],
            'fields' => [$fields, fn(PageRequest $request): array => $this->page($consumer->contentFields()->paginateVisibleForCategory($child, $fieldScope, $request))],
            'images' => [$images, fn(PageRequest $request): array => $this->page($consumer->images()->paginateVisibleForCategory($child, $imageScope, $request))],
        ];
        foreach ($reads as [$expected, $read]) {
            self::assertSame($expected, $this->allIds($read, count($expected), 2));
        }

        $category->imageRoles()->softDelete(new SoftDeleteCategoryImageRoleCommand($role));
        self::assertSame([], $this->allIds($reads['images'][1], 0));

        $category->categories()->updateStatus(new UpdateCategoryStatusCommand($root, CategoryStatusEnum::INACTIVE));
        foreach ($reads as $name => [, $read]) {
            self::assertSame([], $this->allIds($read, 0), $name . ' must be hidden by an inactive ancestor.');
        }
    }

    public function testJsonLimitsMatchTheDatabase(): void
    {
        $category = $this->category();
        $categoryId = $category->categories()->create(new CreateCategoryCommand('json'));
        $accepted = [
            'depth' => str_repeat('[', 100) . '1' . str_repeat(']', 100),
            'object-depth' => str_repeat('{"a":', 100) . '1' . str_repeat('}', 100),
            'number' => '[1.7e308, 1e-400]',
        ];
        foreach ($accepted as $key => $value) {
            $id = $category->contentFields()->create($this->json($categoryId, $key, $value));
            self::assertSame($value, $category->contentFields()->getByIdForManagement($id)->value);
        }

        $rejected = [
            str_repeat('[', 101) . str_repeat(']', 101),
            str_repeat('{"a":', 101) . '1' . str_repeat('}', 101),
            '{"a":[1e400]}',
            '-1e400',
        ];
        foreach ($rejected as $value) {
            self::assertFalse($this->databaseAcceptsJson($value));
            try {
                $this->json($categoryId, 'rejected', $value);
                self::fail('A JSON value outside the storage limits must be rejected before any write.');
            } catch (CategoryInvalidArgumentException) {
            }
        }
    }

    private function databaseAcceptsJson(string $value): bool
    {
        try {
            $statement = $this->connection()->prepare('SELECT JSON_VALID(?)');
            $statement->execute([$value]);

            return (int) $statement->fetchColumn() === 1;
        } catch (\PDOException) {
            return false;
        }
    }

    private function category(): CategoryFacadeInterface
    {
        return CategoryFactory::create($this->connection(), new FixedCategoryClock());
    }

    private function field(int $categoryId, string $key, ?string $language): CreateCategoryContentFieldCommand
    {
        return new CreateCategoryContentFieldCommand(
            $categoryId,
            $key,
            $language,
            null,
            CategoryContentFieldFormatEnum::TEXT,
            'value',
        );
    }

    private function json(int $categoryId, string $key, string $value): CreateCategoryContentFieldCommand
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

    /**
     * Follows hasNext from the first page and checks both totals on every page.
     *
     * @param callable(PageRequest): array{ids: list<int>, total: int, filtered: int, hasNext: bool} $read
     * @return list<int>
     */
    private function allIds(callable $read, int $total, int $perPage = 50): array
    {
        $ids = [];
        $number = 1;
        do {
            $page = $read(new PageRequest(page: $number, perPage: $perPage));
            self::assertSame([$total, $total], [$page['total'], $page['filtered']]);
            $ids = [...$ids, ...$page['ids']];
            ++$number;
        } while ($page['hasNext']);

        return $ids;
    }

    /**
     * @template TItem of CategoryDTO|CategoryContentDTO|CategoryContentFieldDTO|CategoryImageAssignmentDTO
     *
     * @param PageResultDTO<TItem> $page
     * @return array{ids: list<int>, total: int, filtered: int, hasNext: bool}
     */
    private function page(PageResultDTO $page): array
    {
        return [
            'ids' => array_map(
                static fn(CategoryDTO|CategoryContentDTO|CategoryContentFieldDTO|CategoryImageAssignmentDTO $item): int => $item->id,
                $page->data,
            ),
            'total' => $page->total,
            'filtered' => $page->filtered,
            'hasNext' => $page->hasNext,
        ];
    }
}
