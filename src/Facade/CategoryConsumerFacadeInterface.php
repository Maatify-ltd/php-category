<?php

declare(strict_types=1);

namespace Maatify\Category\Facade;

use Maatify\Category\Category\Query\Consumer\Facade\CategoryConsumerApiInterface;
use Maatify\Category\Content\Query\Consumer\Facade\ContentConsumerApiInterface;
use Maatify\Category\ContentField\Query\Consumer\Facade\ContentFieldConsumerApiInterface;
use Maatify\Category\ImageAssignment\Query\Consumer\Facade\ImageAssignmentConsumerApiInterface;

/**
 * Read-only entry point for the records that a consumer can see.
 *
 * A Host can inject this contract alone where it only displays data. It limits the
 * available PHP operations and does not replace Host authorization.
 */
interface CategoryConsumerFacadeInterface
{
    public function categories(): CategoryConsumerApiInterface;

    public function contents(): ContentConsumerApiInterface;

    public function contentFields(): ContentFieldConsumerApiInterface;

    public function images(): ImageAssignmentConsumerApiInterface;
}
