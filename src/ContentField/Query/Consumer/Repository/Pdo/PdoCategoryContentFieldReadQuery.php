<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Consumer\Repository\Pdo;

use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Common\Repository\Pdo\PdoReadQuerySupport;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\Consumer\Repository\CategoryContentFieldReadQueryInterface;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Dedicated PDO adapter for visible Content Field query behavior. */
final readonly class PdoCategoryContentFieldReadQuery extends PdoReadQuerySupport implements CategoryContentFieldReadQueryInterface
{
    private const CATEGORY_TABLE = 'maa_category_categories';
    private const CONTENT_FIELD_TABLE = 'maa_category_category_content_fields';
    private const COLUMNS = '`field`.`id`, `field`.`category_id`, `field`.`field_key`, '
        . '`field`.`language_code`, `field`.`platform`, `field`.`format`, `field`.`value`, '
        . '`field`.`display_order`, `field`.`created_at`, `field`.`updated_at`, `field`.`deleted_at`';

    public function __construct(
        private PDO $pdo,
        private ClockInterface $clock,
    ) {}

    /** Lists fields for the exact requested scope, with no fallback. */
    public function listVisibleContentFields(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentFieldCollectionDTO {
        [$scopeSql, $params] = $this->visibleScope($categoryId, $scope);
        $statement = $this->pdo->prepare(
            $this->visibleSql(self::COLUMNS, $scopeSql)
            . ' ORDER BY `field`.`display_order` ASC, `field`.`id` ASC LIMIT :max_results',
        );
        $this->executeBounded($statement, $params, $criteria->maxResults);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateField($row);
        }

        /** @var list<CategoryContentFieldDTO> $items */
        return new CategoryContentFieldCollectionDTO($items);
    }

    /** {@inheritDoc} */
    public function paginateVisibleContentFields(
        int $categoryId,
        CategoryContentFieldScopeDTO $scope,
        PageRequest $pageRequest,
    ): PageResultDTO {
        [$scopeSql, $params] = $this->visibleScope($categoryId, $scope);

        return $this->paginateVisible(
            $this->pdo,
            $this->visibleSql('COUNT(*)', $scopeSql),
            $this->visibleSql(self::COLUMNS, $scopeSql),
            $params,
            $pageRequest,
            'field',
            'display_order',
            fn(array $row): CategoryContentFieldDTO => $this->hydrateField($row),
        );
    }

    /** Builds the visible Content Field read shared by the bounded list and its pages. */
    private function visibleSql(string $columns, string $scopeSql): string
    {
        return 'WITH RECURSIVE `category_ancestors` AS ('
            . 'SELECT `id`, `parent_id`, `status`, `deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `id` = :field_ancestor_start_id '
            . 'UNION ALL '
            . 'SELECT `parent`.`id`, `parent`.`parent_id`, `parent`.`status`, `parent`.`deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `parent` '
            . 'INNER JOIN `category_ancestors` AS `child` '
            . 'ON `child`.`parent_id` = `parent`.`id`'
            . ') '
            . 'SELECT ' . $columns . ' '
            . 'FROM `' . self::CONTENT_FIELD_TABLE . '` AS `field` '
            . 'WHERE `field`.`category_id` = :field_category_id '
            . 'AND `field`.`deleted_at` IS NULL '
            . 'AND EXISTS (SELECT 1 FROM `category_ancestors` AS `visible_category` '
            . 'WHERE `visible_category`.`id` = :visible_field_category_id) '
            . 'AND NOT EXISTS (SELECT 1 FROM `category_ancestors` AS `ancestor` '
            . 'WHERE `ancestor`.`status` <> \'active\' OR `ancestor`.`deleted_at` IS NOT NULL) '
            . 'AND ' . $scopeSql;
    }

    /**
     * Builds the exact scope predicate and every parameter of the visible read.
     *
     * @return array{string, array<string, int|string>}
     */
    private function visibleScope(int $categoryId, CategoryContentFieldScopeDTO $scope): array
    {
        $scopeWhere = [];
        $scopeParams = [];
        if ($scope->languageCode === null) {
            $scopeWhere[] = '`field`.`language_code` IS NULL';
        } else {
            $scopeWhere[] = '`field`.`language_code` = :field_language_code';
            $scopeParams['field_language_code'] = $scope->languageCode;
        }
        if ($scope->platform === null) {
            $scopeWhere[] = '`field`.`platform` IS NULL';
        } else {
            $scopeWhere[] = '`field`.`platform` = :field_platform';
            $scopeParams['field_platform'] = $scope->platform;
        }

        return [implode(' AND ', $scopeWhere), array_merge([
            'field_ancestor_start_id' => $categoryId,
            'field_category_id' => $categoryId,
            'visible_field_category_id' => $categoryId,
        ], $scopeParams)];
    }

    /** @param array<string, mixed> $row */
    private function hydrateField(array $row): CategoryContentFieldDTO
    {
        $format = $this->stringValue($row, 'format');
        try {
            $fieldFormat = CategoryContentFieldFormatEnum::from($format);
        } catch (\ValueError $exception) {
            throw CategoryPersistenceException::invalidStorageValue('format', $exception);
        }

        return new CategoryContentFieldDTO(
            id: $this->integerValue($row, 'id'),
            categoryId: $this->integerValue($row, 'category_id'),
            fieldKey: $this->stringValue($row, 'field_key'),
            languageCode: $this->nullableStringValue($row, 'language_code'),
            platform: $this->nullableStringValue($row, 'platform'),
            format: $fieldFormat,
            value: $this->stringValue($row, 'value'),
            displayOrder: $this->integerValue($row, 'display_order'),
            createdAt: $this->timestampValue($row, 'created_at', $this->clock),
            updatedAt: $this->timestampValue($row, 'updated_at', $this->clock),
            deletedAt: $this->nullableTimestampValue($row, 'deleted_at', $this->clock),
        );
    }
}
