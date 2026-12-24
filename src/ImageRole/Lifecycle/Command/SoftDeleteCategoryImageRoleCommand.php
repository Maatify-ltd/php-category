<?php

declare(strict_types=1);

namespace Maatify\Category\ImageRole\Lifecycle\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;

/** Validated soft-delete operation for a Category Image Role. */
final readonly class SoftDeleteCategoryImageRoleCommand implements \JsonSerializable
{
    public int $roleId;

    /** @param int|string $roleId */
    public function __construct(mixed $roleId)
    {
        $this->roleId = (new CategoryIdDTO($roleId, 'roleId'))->value;
    }

    /** @return array{roleId: int} */
    public function jsonSerialize(): mixed
    {
        return ['roleId' => $this->roleId];
    }
}
