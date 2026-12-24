<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Assignment\Command;

use Maatify\Category\Common\DTO\CategoryIdDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;

/** Validated command for assigning a host Media Asset to a Category scope. */
final readonly class CreateCategoryImageAssignmentCommand implements \JsonSerializable
{
    public int $categoryId;
    public int $mediaAssetId;
    public CategoryImageAssignmentScopeDTO $scope;
    public ?string $languageCode;
    public ?string $platform;
    public ?int $roleId;

    /**
     * Accepts a Host-owned Media Asset ID. An omitted scope selects null language, platform, and Role.
     *
     * @param int|string $categoryId
     * @param int|string $mediaAssetId
     */
    public function __construct(
        mixed $categoryId,
        mixed $mediaAssetId,
        ?CategoryImageAssignmentScopeDTO $scope = null,
    ) {
        $this->categoryId = (new CategoryIdDTO($categoryId, 'categoryId'))->value;
        $this->mediaAssetId = (new CategoryIdDTO($mediaAssetId, 'mediaAssetId'))->value;
        $this->scope = $scope ?? new CategoryImageAssignmentScopeDTO();
        $this->languageCode = $this->scope->languageCode;
        $this->platform = $this->scope->platform;
        $this->roleId = $this->scope->roleId;
    }

    /** @return array{categoryId: int, mediaAssetId: int, languageCode: ?string, platform: ?string, roleId: ?int} */
    public function jsonSerialize(): mixed
    {
        return [
            'categoryId' => $this->categoryId,
            'mediaAssetId' => $this->mediaAssetId,
            'languageCode' => $this->languageCode,
            'platform' => $this->platform,
            'roleId' => $this->roleId,
        ];
    }
}
