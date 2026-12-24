<?php

declare(strict_types=1);

namespace Maatify\Category\Facade;

use Maatify\Category\Category\Query\Consumer\Facade\CategoryConsumerApiInterface;
use Maatify\Category\Content\Query\Consumer\Facade\ContentConsumerApiInterface;
use Maatify\Category\ContentField\Query\Consumer\Facade\ContentFieldConsumerApiInterface;
use Maatify\Category\ImageAssignment\Query\Consumer\Facade\ImageAssignmentConsumerApiInterface;

/** Groups the four read-only Domain APIs. */
final readonly class CategoryConsumerFacade implements CategoryConsumerFacadeInterface
{
    public function __construct(
        private CategoryConsumerApiInterface $categories,
        private ContentConsumerApiInterface $contents,
        private ContentFieldConsumerApiInterface $contentFields,
        private ImageAssignmentConsumerApiInterface $images,
    ) {}

    public function categories(): CategoryConsumerApiInterface
    {
        return $this->categories;
    }

    public function contents(): ContentConsumerApiInterface
    {
        return $this->contents;
    }

    public function contentFields(): ContentFieldConsumerApiInterface
    {
        return $this->contentFields;
    }

    public function images(): ImageAssignmentConsumerApiInterface
    {
        return $this->images;
    }
}
