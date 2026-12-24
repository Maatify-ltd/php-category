<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Query\Management\Criteria;

use Maatify\Category\Common\Enum\CategoryDeletedStateEnum;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;

/** Bounded management criteria for Category Content Field reads. */
final readonly class CategoryContentFieldListCriteriaDTO implements \JsonSerializable
{
    public const DEFAULT_MAX_RESULTS = 100;
    public const MAX_MAX_RESULTS = 100;

    /**
     * A null Category, key, or scope adds no filter. In a supplied scope, a null language or platform
     * matches only null. A key must be nonblank and at most 100 characters.
     *
     * maxResults (1 to 100) bounds list reads only; paginated reads use the page request.
     */
    public function __construct(
        public ?int $categoryId = null,
        public ?string $fieldKey = null,
        public ?CategoryContentFieldScopeDTO $scope = null,
        public CategoryDeletedStateEnum $deletedState = CategoryDeletedStateEnum::NON_DELETED,
        public int $maxResults = self::DEFAULT_MAX_RESULTS,
    ) {
        if ($categoryId !== null && $categoryId < 1) {
            throw CategoryInvalidArgumentException::nonPositiveId('categoryId');
        }

        if ($fieldKey !== null && trim($fieldKey) === '') {
            throw CategoryInvalidArgumentException::emptyField('fieldKey');
        }

        if ($fieldKey !== null && mb_strlen($fieldKey) > 100) {
            throw CategoryInvalidArgumentException::fieldTooLong('fieldKey', 100);
        }

        if ($maxResults < 1 || $maxResults > self::MAX_MAX_RESULTS) {
            throw CategoryInvalidArgumentException::invalidListLimit($maxResults, self::MAX_MAX_RESULTS);
        }
    }

    /** @return array{categoryId: ?int, fieldKey: ?string, scope: ?array{languageCode: ?string, platform: ?string}, deletedState: string, maxResults: int} */
    public function jsonSerialize(): mixed
    {
        return [
            'categoryId' => $this->categoryId,
            'fieldKey' => $this->fieldKey,
            'scope' => $this->scope?->jsonSerialize(),
            'deletedState' => $this->deletedState->value,
            'maxResults' => $this->maxResults,
        ];
    }
}
