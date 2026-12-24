<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Query\Management\Criteria;

use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\ImageAssignment\Query\Management\Enum\CategoryImageAssignmentRoleFilterModeEnum;

/** Explicit management Role filter: omitted, exact NULL, or one concrete Role. */
final readonly class CategoryImageAssignmentRoleFilterDTO implements \JsonSerializable
{
    private function __construct(
        public CategoryImageAssignmentRoleFilterModeEnum $mode,
        public ?int $roleId,
    ) {}

    /** Leaves the management query unrestricted by Role. */
    public static function omitted(): self
    {
        return new self(CategoryImageAssignmentRoleFilterModeEnum::OMITTED, null);
    }

    /** Matches generic assignments without a Role. */
    public static function exactNull(): self
    {
        return new self(CategoryImageAssignmentRoleFilterModeEnum::EXACT_NULL, null);
    }

    /**
     * Matches one Role identified by a positive integer or an accepted decimal string.
     *
     * @param int|string $roleId
     */
    public static function forRole(mixed $roleId): self
    {
        return new self(
            CategoryImageAssignmentRoleFilterModeEnum::CONCRETE,
            (new CategoryIdDTO($roleId, 'roleId'))->value,
        );
    }

    /** @return array{mode: string, roleId: ?int} */
    public function jsonSerialize(): mixed
    {
        return [
            'mode' => $this->mode->value,
            'roleId' => $this->roleId,
        ];
    }
}
