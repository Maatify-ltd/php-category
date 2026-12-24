<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Service;

use DateTimeImmutable;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ContentField\Query\Consumer\Repository\CategoryContentFieldReadQueryInterface;
use Maatify\Category\ContentField\Query\Consumer\Service\ContentFieldConsumerService;
use Maatify\Category\ImageAssignment\Query\Consumer\Service\ImageAssignmentConsumerService;
use Maatify\Category\Content\Query\Consumer\Service\ContentConsumerService;
use Maatify\Category\Category\Query\Consumer\Service\CategoryConsumerService;
use Maatify\Category\Category\Query\Consumer\Repository\CategoryReadQueryInterface;
use Maatify\Category\Content\Query\Consumer\Repository\CategoryContentReadQueryInterface;
use Maatify\Category\ImageAssignment\Query\Consumer\Repository\CategoryImageAssignmentReadQueryInterface;
use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentDTO;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\Category\Lifecycle\Enum\CategoryStatusEnum;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\Category\Exception\CategoryNotFoundException;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use PHPUnit\Framework\TestCase;

final class DomainVisibleReadServiceTest extends TestCase
{
    public function testGetByIdReturnsOnlyTheVisibleCategoryFromTheReader(): void
    {
        $category = $this->category(7);
        $reader = $this->createMock(CategoryReadQueryInterface::class);
        $reader->expects(self::once())
            ->method('findVisibleById')
            ->with(7)
            ->willReturn($category);

        $result = (new CategoryConsumerService($reader))->getById(7);

        self::assertSame($category, $result);
    }

    public function testGetByIdRejectsAnUnavailableCategory(): void
    {
        $reader = $this->createStub(CategoryReadQueryInterface::class);
        $reader->method('findVisibleById')->willReturn(null);

        $this->expectException(CategoryNotFoundException::class);

        (new CategoryConsumerService($reader))->getById(7);
    }

    public function testGetByIdRejectsANonPositiveIdentity(): void
    {
        $this->expectException(CategoryInvalidArgumentException::class);

        (new CategoryConsumerService($this->createStub(CategoryReadQueryInterface::class)))->getById(0);
    }

    public function testListOperationsRejectANonPositiveIdentityBeforeReading(): void
    {
        $categories = $this->createMock(CategoryReadQueryInterface::class);
        $categories->expects(self::never())->method(self::anything());
        $contents = $this->createMock(CategoryContentReadQueryInterface::class);
        $contents->expects(self::never())->method(self::anything());
        $fields = $this->createMock(CategoryContentFieldReadQueryInterface::class);
        $fields->expects(self::never())->method(self::anything());
        $images = $this->createMock(CategoryImageAssignmentReadQueryInterface::class);
        $images->expects(self::never())->method(self::anything());

        $reads = [
            ['parentId', static fn(): mixed => (new CategoryConsumerService($categories))->listChildren(0)],
            ['categoryId', static fn(): mixed => (new ContentConsumerService($contents))->listVisibleForCategory(0)],
            ['categoryId', static fn(): mixed => (new ContentFieldConsumerService($fields))
                ->listVisibleForCategory(0, new CategoryContentFieldScopeDTO())],
            ['categoryId', static fn(): mixed => (new ImageAssignmentConsumerService($images))
                ->listVisibleForCategory(0, new CategoryImageAssignmentScopeDTO())],
            ['parentId', static fn(): mixed => (new CategoryConsumerService($categories))->paginateChildren(0, new PageRequest())],
            ['categoryId', static fn(): mixed => (new ContentConsumerService($contents))
                ->paginateVisibleForCategory(0, new PageRequest())],
            ['categoryId', static fn(): mixed => (new ContentFieldConsumerService($fields))
                ->paginateVisibleForCategory(0, new CategoryContentFieldScopeDTO(), new PageRequest())],
            ['categoryId', static fn(): mixed => (new ImageAssignmentConsumerService($images))
                ->paginateVisibleForCategory(0, new CategoryImageAssignmentScopeDTO(), new PageRequest())],
        ];
        foreach ($reads as [$field, $read]) {
            try {
                $read();
                self::fail('An identity below 1 must be rejected.');
            } catch (CategoryInvalidArgumentException $exception) {
                self::assertStringContainsString($field, $exception->getMessage());
            }
        }
    }

    public function testVisibleListCriteriaRejectsOutOfBoundsMaximums(): void
    {
        $this->expectException(CategoryInvalidArgumentException::class);

        new CategoryVisibleListCriteriaDTO(CategoryVisibleListCriteriaDTO::MAX_MAX_RESULTS + 1);
    }

    public function testListOperationsReturnTypedCollectionsFromTheReader(): void
    {
        $categories = new CategoryCollectionDTO([$this->category(1)]);
        $contents = new CategoryContentCollectionDTO([$this->content(2)]);
        $imageAssignments = new CategoryImageAssignmentCollectionDTO([$this->imageAssignment(3)]);
        $scope = new CategoryImageAssignmentScopeDTO('en-US', 'web');
        $criteria = new CategoryVisibleListCriteriaDTO(2);
        $categoryReader = $this->createMock(CategoryReadQueryInterface::class);
        $categoryReader->expects(self::once())->method('listVisibleRootCategories')->with($criteria)->willReturn($categories);
        $categoryReader->expects(self::once())->method('listVisibleChildren')->with(1, $criteria)->willReturn($categories);
        $contentReader = $this->createMock(CategoryContentReadQueryInterface::class);
        $contentReader->expects(self::once())->method('listVisibleContents')->with(1, $criteria)->willReturn($contents);
        $assignmentReader = $this->createMock(CategoryImageAssignmentReadQueryInterface::class);
        $assignmentReader->expects(self::once())
            ->method('listVisibleImageAssignments')
            ->with(1, $scope, $criteria)
            ->willReturn($imageAssignments);
        $service = new CategoryConsumerService($categoryReader);

        self::assertSame($categories, $service->listRootCategories($criteria));
        self::assertSame($categories, $service->listChildren(1, $criteria));
        self::assertSame($contents, (new ContentConsumerService($contentReader))->listVisibleForCategory(1, $criteria));
        self::assertSame($imageAssignments, (new ImageAssignmentConsumerService($assignmentReader))->listVisibleForCategory(1, $scope, $criteria));
    }

    private function category(int $id): CategoryDTO
    {
        $timestamp = new DateTimeImmutable('2026-01-01 00:00:00 Africa/Cairo');

        return new CategoryDTO(
            id: $id,
            parentId: null,
            code: 'category-' . $id,
            status: CategoryStatusEnum::ACTIVE,
            displayOrder: 1,
            createdAt: $timestamp,
            updatedAt: $timestamp,
            deletedAt: null,
        );
    }

    private function content(int $id): CategoryContentDTO
    {
        $timestamp = new DateTimeImmutable('2026-01-01 00:00:00 Africa/Cairo');

        return new CategoryContentDTO(
            id: $id,
            categoryId: 1,
            languageCode: 'en-US',
            name: 'Category',
            description: null,
            createdAt: $timestamp,
            updatedAt: $timestamp,
            deletedAt: null,
        );
    }

    private function imageAssignment(int $id): CategoryImageAssignmentDTO
    {
        $timestamp = new DateTimeImmutable('2026-01-01 00:00:00 Africa/Cairo');

        return new CategoryImageAssignmentDTO(
            id: $id,
            categoryId: 1,
            mediaAssetId: 900,
            languageCode: 'en-US',
            platform: 'web',
            displayOrder: 1,
            createdAt: $timestamp,
            updatedAt: $timestamp,
            deletedAt: null,
        );
    }
}
