<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Hierarchy\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;

/** Validated command for moving a Category to a new parent or to the root. */
final readonly class MoveCategoryCommand implements \JsonSerializable
{
    public int $categoryId;
    public ?int $parentId;

    /**
     * A null parent selects the root. A Category identity cannot also be the proposed parent.
     *
     * @param int|string $categoryId
     * @param int|string|null $parentId
     */
    public function __construct(mixed $categoryId, mixed $parentId)
    {
        $normalizedCategoryId = (new CategoryIdDTO($categoryId, 'categoryId'))->value;
        $normalizedParentId = $parentId === null
            ? null
            : (new CategoryIdDTO($parentId, 'parentId'))->value;

        if ($normalizedCategoryId === $normalizedParentId) {
            throw CategoryInvalidArgumentException::selfParent($normalizedCategoryId);
        }

        $this->categoryId = $normalizedCategoryId;
        $this->parentId = $normalizedParentId;
    }

    /** @return array{categoryId: int, parentId: ?int} */
    public function jsonSerialize(): mixed
    {
        return [
            'categoryId' => $this->categoryId,
            'parentId' => $this->parentId,
        ];
    }
}
