<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Query\Consumer\Repository\Pdo;

use Maatify\Category\Common\Repository\Pdo\PdoReadQuerySupport;
use Maatify\Category\Content\Query\Consumer\Repository\CategoryContentReadQueryInterface;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Dedicated PDO adapter for visible Category Content query behavior. */
final readonly class PdoCategoryContentReadQuery extends PdoReadQuerySupport implements CategoryContentReadQueryInterface
{
    private const CATEGORY_TABLE = 'maa_category_categories';
    private const CONTENT_TABLE = 'maa_category_category_contents';
    private const COLUMNS = '`content`.`id`, `content`.`category_id`, '
        . '`content`.`language_code`, `content`.`name`, `content`.`description`, '
        . '`content`.`created_at`, `content`.`updated_at`, `content`.`deleted_at`';

    public function __construct(
        private PDO $pdo,
        private ClockInterface $clock,
    ) {}

    /**
     * Lists non-deleted contents for a visible Category in language-code
     * order. The Package validates the syntactic/storage contract; the Host
     * validates semantic language support and owns fallback/locale policy.
     */
    public function listVisibleContents(
        int $categoryId,
        CategoryVisibleListCriteriaDTO $criteria = new CategoryVisibleListCriteriaDTO(),
    ): CategoryContentCollectionDTO {
        $statement = $this->pdo->prepare(
            $this->visibleSql(self::COLUMNS)
            . 'ORDER BY `content`.`language_code` ASC, `content`.`id` ASC LIMIT :max_results',
        );
        $this->executeBounded($statement, $this->visibleParams($categoryId), $criteria->maxResults);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateContent($row);
        }

        /** @var list<CategoryContentDTO> $items */
        return new CategoryContentCollectionDTO($items);
    }

    /** {@inheritDoc} */
    public function paginateVisibleContents(
        int $categoryId,
        PageRequest $pageRequest,
    ): PageResultDTO {
        return $this->paginateVisible(
            $this->pdo,
            $this->visibleSql('COUNT(*)'),
            $this->visibleSql(self::COLUMNS),
            $this->visibleParams($categoryId),
            $pageRequest,
            'content',
            'language_code',
            fn(array $row): CategoryContentDTO => $this->hydrateContent($row),
        );
    }

    /** Builds the visible Content read shared by the bounded list and its pages. */
    private function visibleSql(string $columns): string
    {
        return 'WITH RECURSIVE `category_ancestors` AS ('
            . 'SELECT `id`, `parent_id`, `status`, `deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `id` = :content_ancestor_start_id '
            . 'UNION ALL '
            . 'SELECT `parent`.`id`, `parent`.`parent_id`, `parent`.`status`, `parent`.`deleted_at` '
            . 'FROM `' . self::CATEGORY_TABLE . '` AS `parent` '
            . 'INNER JOIN `category_ancestors` AS `child` '
            . 'ON `child`.`parent_id` = `parent`.`id`'
            . ') '
            . 'SELECT ' . $columns . ' '
            . 'FROM `' . self::CONTENT_TABLE . '` AS `content` '
            . 'WHERE `content`.`category_id` = :content_category_id '
            . 'AND `content`.`deleted_at` IS NULL '
            . 'AND EXISTS (SELECT 1 FROM `category_ancestors` AS `visible_category` '
            . 'WHERE `visible_category`.`id` = :visible_content_category_id) '
            . 'AND NOT EXISTS (SELECT 1 FROM `category_ancestors` AS `ancestor` '
            . 'WHERE `ancestor`.`status` <> \'active\' OR `ancestor`.`deleted_at` IS NOT NULL) ';
    }

    /** @return array<string, int> */
    private function visibleParams(int $categoryId): array
    {
        return [
            'content_ancestor_start_id' => $categoryId,
            'content_category_id' => $categoryId,
            'visible_content_category_id' => $categoryId,
        ];
    }

    /** @param array<string, mixed> $row */
    private function hydrateContent(array $row): CategoryContentDTO
    {
        return new CategoryContentDTO(
            id: $this->integerValue($row, 'id'),
            categoryId: $this->integerValue($row, 'category_id'),
            languageCode: $this->nullableStringValue($row, 'language_code'),
            name: $this->stringValue($row, 'name'),
            description: $this->nullableStringValue($row, 'description'),
            createdAt: $this->timestampValue($row, 'created_at', $this->clock),
            updatedAt: $this->timestampValue($row, 'updated_at', $this->clock),
            deletedAt: $this->nullableTimestampValue($row, 'deleted_at', $this->clock),
        );
    }
}
