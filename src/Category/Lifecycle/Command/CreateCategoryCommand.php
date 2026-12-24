<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Lifecycle\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\Category\Lifecycle\Enum\CategoryStatusEnum;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;

/**
 * Validated command for creating a Category.
 *
 * Display order is intentionally absent; creation-time ordering belongs to
 * the persistence adapter and the shared ordering contract.
 */
final readonly class CreateCategoryCommand implements \JsonSerializable
{
    public string $code;
    public ?int $parentId;
    public CategoryStatusEnum $status;

    /**
     * The code must be nonblank and at most 100 characters. A null parent creates a root Category.
     *
     * @param int|string|null $parentId
     */
    public function __construct(
        string $code,
        mixed $parentId = null,
        CategoryStatusEnum $status = CategoryStatusEnum::ACTIVE,
    ) {
        if (trim($code) === '') {
            throw CategoryInvalidArgumentException::emptyField('code');
        }

        if (mb_strlen($code) > 100) {
            throw CategoryInvalidArgumentException::fieldTooLong('code', 100);
        }

        $this->code = $code;
        $this->parentId = $parentId === null
            ? null
            : (new CategoryIdDTO($parentId, 'parentId'))->value;
        $this->status = $status;
    }

    /** @return array{code: string, parentId: ?int, status: string} */
    public function jsonSerialize(): mixed
    {
        return [
            'code' => $this->code,
            'parentId' => $this->parentId,
            'status' => $this->status->value,
        ];
    }
}
