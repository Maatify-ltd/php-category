<?php

declare(strict_types=1);

namespace Maatify\Category\Facade;

use Maatify\Category\Category\Facade\CategoryApiInterface;
use Maatify\Category\Content\Facade\ContentApiInterface;
use Maatify\Category\ContentField\Facade\ContentFieldApiInterface;
use Maatify\Category\ImageAssignment\Facade\ImageAssignmentApiInterface;
use Maatify\Category\ImageRole\Facade\ImageRoleApiInterface;

/** Entry point exposing the five Domain APIs backed by the configured Host dependencies. */
interface CategoryFacadeInterface
{
    public function categories(): CategoryApiInterface;

    public function contents(): ContentApiInterface;

    public function contentFields(): ContentFieldApiInterface;

    public function imageRoles(): ImageRoleApiInterface;

    /** Returns Category Image Assignments, not Media upload/storage APIs. */
    public function images(): ImageAssignmentApiInterface;
}
