<?php

declare(strict_types=1);

namespace Maatify\Category\Facade;

use Maatify\Category\Category\Facade\CategoryApiInterface;
use Maatify\Category\Content\Facade\ContentApiInterface;
use Maatify\Category\ContentField\Facade\ContentFieldApiInterface;
use Maatify\Category\ImageAssignment\Facade\ImageAssignmentApiInterface;
use Maatify\Category\ImageRole\Facade\ImageRoleApiInterface;

/** Package-level access point containing only Domain API references. */
final readonly class CategoryFacade implements CategoryFacadeInterface
{
    public function __construct(
        private CategoryApiInterface $categories,
        private ContentApiInterface $contents,
        private ContentFieldApiInterface $contentFields,
        private ImageRoleApiInterface $imageRoles,
        private ImageAssignmentApiInterface $images,
        private CategoryConsumerFacadeInterface $consumer,
    ) {}

    public function categories(): CategoryApiInterface
    {
        return $this->categories;
    }

    public function contents(): ContentApiInterface
    {
        return $this->contents;
    }

    public function contentFields(): ContentFieldApiInterface
    {
        return $this->contentFields;
    }

    public function imageRoles(): ImageRoleApiInterface
    {
        return $this->imageRoles;
    }

    public function images(): ImageAssignmentApiInterface
    {
        return $this->images;
    }

    public function consumer(): CategoryConsumerFacadeInterface
    {
        return $this->consumer;
    }
}
