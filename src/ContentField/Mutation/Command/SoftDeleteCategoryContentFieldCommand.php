<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Mutation\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;

/** Validated soft-delete operation for a Category Content Field. */
final readonly class SoftDeleteCategoryContentFieldCommand implements \JsonSerializable
{
    public int $fieldId;

    /** @param int|string $fieldId */
    public function __construct(mixed $fieldId)
    {
        $this->fieldId = (new CategoryIdDTO($fieldId, 'fieldId'))->value;
    }

    /** @return array{fieldId: int} */
    public function jsonSerialize(): mixed
    {
        return ['fieldId' => $this->fieldId];
    }
}
