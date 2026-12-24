<?php

declare(strict_types=1);

namespace Maatify\Category\ContentField\Mutation\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum;

/** Replaces the format and value of a Content Field; its identity is immutable. */
final readonly class UpdateCategoryContentFieldCommand implements \JsonSerializable
{
    public int $fieldId;

    /**
     * The value must be valid JSON within the storage limits when the format is JSON.
     *
     * @param int|string $fieldId
     */
    public function __construct(
        mixed $fieldId,
        public CategoryContentFieldFormatEnum $format,
        public string $value,
    ) {
        $this->fieldId = (new CategoryIdDTO($fieldId, 'fieldId'))->value;
        $this->format->assertStorableValue($this->value);
    }

    /** @return array{fieldId: int, format: string, value: string} */
    public function jsonSerialize(): mixed
    {
        return [
            'fieldId' => $this->fieldId,
            'format' => $this->format->value,
            'value' => $this->value,
        ];
    }
}
