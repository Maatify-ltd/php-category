<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Query\Consumer\Repository\Pdo;

use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Common\Repository\Pdo\PdoReadQuerySupport;
use Maatify\Category\Category\Lifecycle\Enum\CategoryStatusEnum;
use Maatify\Category\Category\Query\Consumer\Repository\CategoryReadQueryInterface;
use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Dedicated PDO adapter for visible Category query behavior. */
final readonly class PdoCategoryReadQuery extends PdoReadQuerySupport implements CategoryReadQueryInterface
{
    private const CATEGORY_TABLE = 'maa_category_categories';
    private const ROOT_COLUMNS = '`category`.`id`, `category`.`parent_id`, `category`.`code`, `category`.`status`, '
        . '`category`.`display_order`, `category`.`created_at`, `category`.`updated_at`, `category`.`deleted_at`';
    private const CHILD_COLUMNS = '`child`.`id`, `child`.`parent_id`, `child`.`code`, `child`.`status`, '
        . '`child`.`display_order`, `child`.`created_at`, `child`.`updated_at`, `child`.`deleted_at`';

    public function __construct(
        private PDO $pdo,
        private ClockInterface $clock,
    ) {}

    /** {@inheritDoc} */
    public function findVisibleById(int $categoryId): ?CategoryDTO
    {
        $statement = $this->pdo->prepare(
            'WITH RECURSIVE `category_ancestors` AS ('
            . 'SELECT `id`, `parent_id`, `status`, `deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `id` = :ancestor_category_id '
            . 'UNION ALL '
            . 'SELECT `parent`.`id`, `parent`.`parent_id`, `parent`.`status`, `parent`.`deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `parent` '
            . 'INNER JOIN `category_ancestors` AS `child` '
            . 'ON `child`.`parent_id` = `parent`.`id`'
            . ') '
            . 'SELECT `id`, `parent_id`, `code`, `status`, `display_order`, '
            . '`created_at`, `updated_at`, `deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `category` '
            . 'WHERE `category`.`id` = :visible_category_id '
            . 'AND `category`.`status` = \'active\' '
            . 'AND `category`.`deleted_at` IS NULL '
            . 'AND NOT EXISTS ('
            . 'SELECT 1 FROM `category_ancestors` AS `ancestor` '
            . 'WHERE `ancestor`.`status` <> \'active\' '
            . 'OR `ancestor`.`deleted_at` IS NOT NULL'
            . ') LIMIT 1',
        );
        $statement->execute([
            'ancestor_category_id' => $categoryId,
            'visible_category_id' => $categoryId,
        ]);
        /** @var array<string, mixed>|false $row */
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateCategory($row) : null;
    }

    /** {@inheritDoc} */
    public function listVisibleRootCategories(
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO {
        $statement = $this->pdo->prepare(
            $this->visibleRootsSql(self::ROOT_COLUMNS)
            . 'ORDER BY `category`.`display_order` ASC, `category`.`id` ASC LIMIT :max_results',
        );
        $this->executeBounded($statement, [], $criteria->maxResults);

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $this->hydrateCategories($rows);
    }

    /** {@inheritDoc} */
    public function listVisibleChildren(
        int $parentId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryCollectionDTO {
        $statement = $this->pdo->prepare(
            $this->visibleChildrenSql(self::CHILD_COLUMNS)
            . 'ORDER BY `child`.`display_order` ASC, `child`.`id` ASC LIMIT :max_results',
        );
        $this->executeBounded($statement, $this->visibleChildrenParams($parentId), $criteria->maxResults);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $this->hydrateCategories($rows);
    }

    /** {@inheritDoc} */
    public function paginateVisibleRootCategories(PageRequest $pageRequest): PageResultDTO
    {
        return $this->paginateVisible(
            $this->pdo,
            $this->visibleRootsSql('COUNT(*)'),
            $this->visibleRootsSql(self::ROOT_COLUMNS),
            [],
            $pageRequest,
            'category',
            'display_order',
            fn(array $row): CategoryDTO => $this->hydrateCategory($row),
        );
    }

    /** {@inheritDoc} */
    public function paginateVisibleChildren(int $parentId, PageRequest $pageRequest): PageResultDTO
    {
        return $this->paginateVisible(
            $this->pdo,
            $this->visibleChildrenSql('COUNT(*)'),
            $this->visibleChildrenSql(self::CHILD_COLUMNS),
            $this->visibleChildrenParams($parentId),
            $pageRequest,
            'child',
            'display_order',
            fn(array $row): CategoryDTO => $this->hydrateCategory($row),
        );
    }

    /** Builds the visible root read shared by the bounded list and its pages. */
    private function visibleRootsSql(string $columns): string
    {
        return 'SELECT ' . $columns . ' '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `category` '
            . 'WHERE `category`.`parent_id` IS NULL AND `category`.`status` = \'active\' '
            . 'AND `category`.`deleted_at` IS NULL ';
    }

    /** Builds the visible child read shared by the bounded list and its pages. */
    private function visibleChildrenSql(string $columns): string
    {
        return 'WITH RECURSIVE `category_ancestors` AS ('
            . 'SELECT `id`, `parent_id`, `status`, `deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `id` = :ancestor_start_id '
            . 'UNION ALL '
            . 'SELECT `parent`.`id`, `parent`.`parent_id`, `parent`.`status`, `parent`.`deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `parent` '
            . 'INNER JOIN `category_ancestors` AS `child` '
            . 'ON `child`.`parent_id` = `parent`.`id`'
            . ') '
            . 'SELECT ' . $columns . ' '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `child` '
            . 'WHERE `child`.`parent_id` = :children_parent_id '
            . 'AND `child`.`status` = \'active\' AND `child`.`deleted_at` IS NULL '
            . 'AND EXISTS (SELECT 1 FROM `category_ancestors` AS `requested_parent` '
            . 'WHERE `requested_parent`.`id` = :requested_parent_id) '
            . 'AND NOT EXISTS (SELECT 1 FROM `category_ancestors` AS `ancestor` '
            . 'WHERE `ancestor`.`status` <> \'active\' OR `ancestor`.`deleted_at` IS NOT NULL) ';
    }

    /** @return array<string, int> */
    private function visibleChildrenParams(int $parentId): array
    {
        return [
            'ancestor_start_id' => $parentId,
            'children_parent_id' => $parentId,
            'requested_parent_id' => $parentId,
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function hydrateCategories(array $rows): CategoryCollectionDTO
    {
        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateCategory($row);
        }

        /** @var list<CategoryDTO> $items */
        return new CategoryCollectionDTO($items);
    }

    /** @param array<string, mixed> $row */
    private function hydrateCategory(array $row): CategoryDTO
    {
        $status = $row['status'] ?? null;
        if (!is_string($status)) {
            throw CategoryPersistenceException::unexpectedColumnType('status');
        }
        try {
            $categoryStatus = CategoryStatusEnum::from($status);
        } catch (\ValueError $exception) {
            throw CategoryPersistenceException::invalidStorageValue('status', $exception);
        }

        return new CategoryDTO(
            id: $this->integerValue($row, 'id'),
            parentId: $this->nullableIntegerValue($row, 'parent_id'),
            code: $this->stringValue($row, 'code'),
            status: $categoryStatus,
            displayOrder: $this->integerValue($row, 'display_order'),
            createdAt: $this->timestampValue($row, 'created_at', $this->clock),
            updatedAt: $this->timestampValue($row, 'updated_at', $this->clock),
            deletedAt: $this->nullableTimestampValue($row, 'deleted_at', $this->clock),
        );
    }
}
