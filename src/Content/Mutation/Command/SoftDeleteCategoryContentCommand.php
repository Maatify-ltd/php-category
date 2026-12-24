<?php

declare(strict_types=1);

namespace Maatify\Category\Content\Mutation\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;

/** Validated command for soft-deleting a Category Content. */
final readonly class SoftDeleteCategoryContentCommand implements \JsonSerializable
{
    public int $contentId;

    /** @param int|string $contentId */
    public function __construct(mixed $contentId)
    {
        $this->contentId = (new CategoryIdDTO($contentId, 'contentId'))->value;
    }

    /** @return array{contentId: int} */
    public function jsonSerialize(): mixed
    {
        return ['contentId' => $this->contentId];
    }
}
