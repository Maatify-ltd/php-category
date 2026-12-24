<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Service;

use Maatify\Category\Content\Query\Management\Repository\CategoryContentManagementReadQueryInterface;
use Maatify\Category\Content\Query\Repository\CategoryContentQueryReaderInterface;
use Maatify\Category\Content\Query\Consumer\Repository\CategoryContentReadQueryInterface;
use Maatify\Category\ContentField\Query\Management\Repository\CategoryContentFieldManagementReadQueryInterface;
use Maatify\Category\ContentField\Query\Repository\CategoryContentFieldQueryReaderInterface;
use Maatify\Category\ContentField\Query\Consumer\Repository\CategoryContentFieldReadQueryInterface;
use Maatify\Category\ImageAssignment\Query\Management\Repository\CategoryImageAssignmentManagementReadQueryInterface;
use Maatify\Category\ImageAssignment\Query\Repository\CategoryImageAssignmentQueryReaderInterface;
use Maatify\Category\ImageAssignment\Query\Consumer\Repository\CategoryImageAssignmentReadQueryInterface;
use Maatify\Category\ImageRole\Query\Repository\CategoryImageRoleManagementReadQueryInterface;
use Maatify\Category\ImageRole\Query\Repository\CategoryImageRoleQueryReaderInterface;
use Maatify\Category\Category\Query\Management\Repository\CategoryManagementReadQueryInterface;
use Maatify\Category\Category\Query\Repository\CategoryQueryReaderInterface;
use Maatify\Category\Category\Query\Consumer\Repository\CategoryReadQueryInterface;
use Maatify\Category\Tests\Unit\Service\Support\FixedClock;
use Maatify\Category\Tests\Unit\Service\Support\InMemoryCategoryTransaction;
use PHPUnit\Framework\TestCase;

/** Test-only construction of isolated domain services with explicit read ports. */
abstract class DomainReadServiceTestCase extends TestCase
{
    protected function categoryService(
        ?CategoryReadQueryInterface $visible = null,
        ?CategoryManagementReadQueryInterface $management = null,
    ): \Maatify\Category\Category\Service\CategoryService {
        return new \Maatify\Category\Category\Service\CategoryService(
            $this->createStub(\Maatify\Category\Category\Repository\CategoryCommandRepositoryInterface::class),
            $this->createStub(CategoryQueryReaderInterface::class),
            $visible ?? $this->createStub(CategoryReadQueryInterface::class),
            $management ?? $this->createStub(CategoryManagementReadQueryInterface::class),
            new InMemoryCategoryTransaction(),
            new FixedClock(),
        );
    }

    protected function contentService(
        ?CategoryContentReadQueryInterface $visible = null,
        ?CategoryContentManagementReadQueryInterface $management = null,
    ): \Maatify\Category\Content\Service\ContentService {
        return new \Maatify\Category\Content\Service\ContentService(
            $this->createStub(\Maatify\Category\Content\Repository\CategoryContentCommandRepositoryInterface::class),
            $this->createStub(CategoryQueryReaderInterface::class),
            $this->createStub(CategoryContentQueryReaderInterface::class),
            $visible ?? $this->createStub(CategoryContentReadQueryInterface::class),
            $management ?? $this->createStub(CategoryContentManagementReadQueryInterface::class),
            new InMemoryCategoryTransaction(),
            new FixedClock(),
        );
    }

    protected function contentFieldService(
        ?CategoryContentFieldReadQueryInterface $visible = null,
        ?CategoryContentFieldManagementReadQueryInterface $management = null,
    ): \Maatify\Category\ContentField\Service\ContentFieldService {
        return new \Maatify\Category\ContentField\Service\ContentFieldService(
            $this->createStub(\Maatify\Category\ContentField\Repository\CategoryContentFieldCommandRepositoryInterface::class),
            $this->createStub(CategoryQueryReaderInterface::class),
            $this->createStub(CategoryContentFieldQueryReaderInterface::class),
            $visible ?? $this->createStub(CategoryContentFieldReadQueryInterface::class),
            $management ?? $this->createStub(CategoryContentFieldManagementReadQueryInterface::class),
            new InMemoryCategoryTransaction(),
            new FixedClock(),
        );
    }

    protected function imageRoleService(
        ?CategoryImageRoleManagementReadQueryInterface $management = null,
    ): \Maatify\Category\ImageRole\Service\ImageRoleService {
        return new \Maatify\Category\ImageRole\Service\ImageRoleService(
            $this->createStub(\Maatify\Category\ImageRole\Repository\CategoryImageRoleCommandRepositoryInterface::class),
            $this->createStub(CategoryImageRoleQueryReaderInterface::class),
            $management ?? $this->createStub(CategoryImageRoleManagementReadQueryInterface::class),
            new InMemoryCategoryTransaction(),
            new FixedClock(),
        );
    }

    protected function imageAssignmentService(
        ?CategoryImageAssignmentReadQueryInterface $visible = null,
        ?CategoryImageAssignmentManagementReadQueryInterface $management = null,
    ): \Maatify\Category\ImageAssignment\Service\ImageAssignmentService {
        return new \Maatify\Category\ImageAssignment\Service\ImageAssignmentService(
            $this->createStub(\Maatify\Category\ImageAssignment\Repository\CategoryImageAssignmentCommandRepositoryInterface::class),
            $this->createStub(CategoryQueryReaderInterface::class),
            $this->createStub(CategoryImageRoleQueryReaderInterface::class),
            $this->createStub(CategoryImageAssignmentQueryReaderInterface::class),
            $visible ?? $this->createStub(CategoryImageAssignmentReadQueryInterface::class),
            $management ?? $this->createStub(CategoryImageAssignmentManagementReadQueryInterface::class),
            new InMemoryCategoryTransaction(),
            new FixedClock(),
        );
    }
}
