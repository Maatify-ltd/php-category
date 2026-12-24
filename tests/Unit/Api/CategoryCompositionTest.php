<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Api;

use DateTimeImmutable;
use Maatify\Category\Facade\CategoryConsumerFacade;
use Maatify\Category\Facade\CategoryConsumerFacadeInterface;
use Maatify\Category\Common\Criteria\CategoryVisibleListCriteriaDTO;
use Maatify\Category\Category\Query\DTO\CategoryCollectionDTO;
use Maatify\Category\Content\Query\DTO\CategoryContentCollectionDTO;
use Maatify\Category\ContentField\Query\DTO\CategoryContentFieldCollectionDTO;
use Maatify\Category\ContentField\DTO\CategoryContentFieldScopeDTO;
use Maatify\Category\ImageAssignment\Query\DTO\CategoryImageAssignmentCollectionDTO;
use Maatify\Category\ImageAssignment\DTO\CategoryImageAssignmentScopeDTO;
use Maatify\Category\Category\Service\CategoryService;
use Maatify\Category\Category\Query\Consumer\Facade\CategoryConsumerApi;
use Maatify\Category\Category\Query\Consumer\Facade\CategoryConsumerApiInterface;
use Maatify\Category\Category\Query\Consumer\Service\CategoryConsumerService;
use Maatify\Category\Category\Query\Consumer\Service\CategoryConsumerServiceInterface;
use Maatify\Category\Content\Service\ContentService;
use Maatify\Category\Content\Query\Consumer\Facade\ContentConsumerApi;
use Maatify\Category\Content\Query\Consumer\Facade\ContentConsumerApiInterface;
use Maatify\Category\Content\Query\Consumer\Service\ContentConsumerService;
use Maatify\Category\Content\Query\Consumer\Service\ContentConsumerServiceInterface;
use Maatify\Category\ContentField\Service\ContentFieldService;
use Maatify\Category\ContentField\Query\Consumer\Facade\ContentFieldConsumerApi;
use Maatify\Category\ContentField\Query\Consumer\Facade\ContentFieldConsumerApiInterface;
use Maatify\Category\ContentField\Query\Consumer\Service\ContentFieldConsumerService;
use Maatify\Category\ContentField\Query\Consumer\Service\ContentFieldConsumerServiceInterface;
use Maatify\Category\ImageAssignment\Service\ImageAssignmentService;
use Maatify\Category\ImageAssignment\Query\Consumer\Facade\ImageAssignmentConsumerApi;
use Maatify\Category\ImageAssignment\Query\Consumer\Facade\ImageAssignmentConsumerApiInterface;
use Maatify\Category\ImageAssignment\Query\Consumer\Service\ImageAssignmentConsumerService;
use Maatify\Category\ImageAssignment\Query\Consumer\Service\ImageAssignmentConsumerServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Maatify\Category\Facade\CategoryFacade;
use Maatify\Category\Factory\CategoryFactory;
use Maatify\Category\Facade\CategoryFacadeInterface;
use Maatify\Category\Category\Facade\CategoryApiInterface;
use Maatify\Category\Category\Facade\CategoryApi;
use Maatify\Category\Content\Facade\ContentApi;
use Maatify\Category\Content\Facade\ContentApiInterface;
use Maatify\Category\Content\Service\ContentServiceInterface;
use Maatify\Category\ContentField\Facade\ContentFieldApi;
use Maatify\Category\ContentField\Facade\ContentFieldApiInterface;
use Maatify\Category\ContentField\Service\ContentFieldServiceInterface;
use Maatify\Category\Category\Service\CategoryServiceInterface;
use Maatify\Category\ImageAssignment\Facade\ImageAssignmentApiInterface;
use Maatify\Category\ImageAssignment\Facade\ImageAssignmentApi;
use Maatify\Category\ImageAssignment\Service\ImageAssignmentServiceInterface;
use Maatify\Category\ImageRole\Facade\ImageRoleApiInterface;
use Maatify\Category\ImageRole\Facade\ImageRoleApi;
use Maatify\Category\ImageRole\Service\ImageRoleServiceInterface;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Lifecycle\Enum\CategoryStatusEnum;
use Maatify\Category\Content\Mutation\Command\CreateCategoryContentCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentDescriptionCommand;
use Maatify\Category\Content\Mutation\Command\UpdateCategoryContentNameCommand;
use Maatify\Category\Category\Query\DTO\CategoryDTO;
use Maatify\Category\ContentField\Mutation\Command\CreateCategoryContentFieldCommand;
use Maatify\Category\ContentField\Mutation\Command\UpdateCategoryContentFieldValueCommand;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Default\Command\ClearCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Default\Command\SetCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Ordering\Command\UpdateCategoryImageAssignmentDisplayOrderCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\CreateCategoryImageRoleCommand;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PHPUnit\Framework\TestCase;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionMethod;
use PDO;

final class CategoryCompositionTest extends TestCase
{
    public function testFacadeExposesExactlyTheFiveDomainApisAndTheConsumerFacade(): void
    {
        $categories = $this->createStub(CategoryApiInterface::class);
        $contents = $this->createStub(ContentApiInterface::class);
        $fields = $this->createStub(ContentFieldApiInterface::class);
        $roles = $this->createStub(ImageRoleApiInterface::class);
        $images = $this->createStub(ImageAssignmentApiInterface::class);
        $consumer = $this->createStub(CategoryConsumerFacadeInterface::class);
        $facade = new CategoryFacade($categories, $contents, $fields, $roles, $images, $consumer);

        self::assertSame($categories, $facade->categories());
        self::assertSame($contents, $facade->contents());
        self::assertSame($fields, $facade->contentFields());
        self::assertSame($roles, $facade->imageRoles());
        self::assertSame($images, $facade->images());
        self::assertSame($consumer, $facade->consumer());

        $methods = array_map(
            static fn(ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(CategoryFacadeInterface::class))->getMethods(),
        );
        self::assertSame(['categories', 'contents', 'contentFields', 'imageRoles', 'images', 'consumer'], $methods);
    }

    public function testEachDomainApiRoutesItsPublicMutationToItsOwnService(): void
    {
        $categoryService = $this->createMock(CategoryServiceInterface::class);
        $categoryService->expects(self::once())->method('create')->willReturn(11);
        self::assertSame(11, (new CategoryApi($categoryService))->create(new CreateCategoryCommand('category')));

        $contentService = $this->createMock(ContentServiceInterface::class);
        $contentService->expects(self::once())->method('create')->willReturn(12);
        self::assertSame(
            12,
            (new ContentApi($contentService))->create(new CreateCategoryContentCommand(11, 'en-US', 'Name', null)),
        );

        $fieldService = $this->createMock(ContentFieldServiceInterface::class);
        $fieldService->expects(self::once())->method('create')->willReturn(13);
        self::assertSame(
            13,
            (new ContentFieldApi($fieldService))->create(
                new CreateCategoryContentFieldCommand(11, 'badge', null, null, \Maatify\Category\ContentField\Enum\CategoryContentFieldFormatEnum::TEXT, 'yes'),
            ),
        );

        $roleService = $this->createMock(ImageRoleServiceInterface::class);
        $roleService->expects(self::once())->method('create')->willReturn(14);
        self::assertSame(14, (new ImageRoleApi($roleService))->create(new CreateCategoryImageRoleCommand('gallery')));

        $imageService = $this->createMock(ImageAssignmentServiceInterface::class);
        $imageService->expects(self::once())->method('assign')->willReturn(15);
        self::assertSame(
            15,
            (new ImageAssignmentApi($imageService))->assign(new CreateCategoryImageAssignmentCommand(11, 99)),
        );

        $imageService->expects(self::once())->method('reorder');
        $imageService->expects(self::once())->method('setDefault');
        $imageService->expects(self::once())->method('clearDefault');
        $imageService->expects(self::once())->method('remove');
        $imageService->expects(self::once())->method('restore');
        $imageApi = new ImageAssignmentApi($imageService);
        $imageApi->reorder(new UpdateCategoryImageAssignmentDisplayOrderCommand(15, 2));
        $imageApi->setDefault(new SetCategoryImageAssignmentDefaultCommand(15));
        $imageApi->clearDefault(new ClearCategoryImageAssignmentDefaultCommand(15));
        $imageApi->remove(new SoftDeleteCategoryImageAssignmentCommand(15));
        $imageApi->restore(new RestoreCategoryImageAssignmentCommand(15));
    }

    public function testCategoryApiRoutesManagementCodeAndPaginationReadsToItsService(): void
    {
        $service = $this->createMock(CategoryServiceInterface::class);
        $criteria = new \Maatify\Category\Category\Query\Management\Criteria\CategoryListCriteriaDTO(search: 'category');
        $pageRequest = new PageRequest(page: 1, perPage: 10, sortBy: 'code', sortDirection: 'ASC');
        $page = new PageResultDTO(
            data: [],
            page: 1,
            perPage: 10,
            total: 0,
            filtered: 0,
            totalPages: 0,
            hasNext: false,
            hasPrevious: false,
            sortBy: 'code',
            sortDirection: SortDirectionEnum::ASC,
        );
        $timestamp = new DateTimeImmutable('2026-01-01 00:00:00 Africa/Cairo');
        $category = new CategoryDTO(
            id: 1,
            parentId: null,
            code: 'category',
            status: CategoryStatusEnum::ACTIVE,
            displayOrder: 1,
            createdAt: $timestamp,
            updatedAt: $timestamp,
            deletedAt: null,
        );
        $service->expects(self::once())
            ->method('getByCode')
            ->with('category')
            ->willReturn($category);
        $service->expects(self::once())
            ->method('paginateForManagement')
            ->with($criteria, $pageRequest)
            ->willReturn($page);

        $api = new CategoryApi($service);

        self::assertSame($category, $api->getByCode('category'));
        self::assertSame($page, $api->paginateForManagement($criteria, $pageRequest));
    }

    public function testDomainApisRouteInlineMutationsToTheirOwnServices(): void
    {
        $contentService = $this->createMock(ContentServiceInterface::class);
        $contentService->expects(self::once())
            ->method('updateName')
            ->with(new UpdateCategoryContentNameCommand(11, 'Updated name'));
        $contentService->expects(self::once())
            ->method('updateDescription')
            ->with(new UpdateCategoryContentDescriptionCommand(11, null));
        $contentApi = new ContentApi($contentService);
        $contentApi->updateName(new UpdateCategoryContentNameCommand(11, 'Updated name'));
        $contentApi->updateDescription(new UpdateCategoryContentDescriptionCommand(11, null));

        $fieldService = $this->createMock(ContentFieldServiceInterface::class);
        $fieldService->expects(self::once())
            ->method('updateValue')
            ->with(new UpdateCategoryContentFieldValueCommand(17, 'Updated value'));
        (new ContentFieldApi($fieldService))->updateValue(
            new UpdateCategoryContentFieldValueCommand(17, 'Updated value'),
        );
    }

    public function testEachDomainApiContractExposesExactlyItsDomainServiceOperations(): void
    {
        $contractServices = [
            CategoryApiInterface::class => CategoryServiceInterface::class,
            ContentApiInterface::class => ContentServiceInterface::class,
            ContentFieldApiInterface::class => ContentFieldServiceInterface::class,
            ImageRoleApiInterface::class => ImageRoleServiceInterface::class,
            ImageAssignmentApiInterface::class => ImageAssignmentServiceInterface::class,
            CategoryConsumerApiInterface::class => CategoryConsumerServiceInterface::class,
            ContentConsumerApiInterface::class => ContentConsumerServiceInterface::class,
            ContentFieldConsumerApiInterface::class => ContentFieldConsumerServiceInterface::class,
            ImageAssignmentConsumerApiInterface::class => ImageAssignmentConsumerServiceInterface::class,
        ];

        foreach ($contractServices as $apiContract => $serviceContract) {
            $apiMethods = $this->methodNames($apiContract);
            $serviceMethods = $this->methodNames($serviceContract);
            sort($apiMethods);
            sort($serviceMethods);

            self::assertSame($serviceMethods, $apiMethods, $apiContract . ' must preserve its service operation surface.');
        }
    }

    public function testConsumerFacadeExposesExactlyTheFourReadOnlyApis(): void
    {
        $categories = $this->createStub(CategoryConsumerApiInterface::class);
        $contents = $this->createStub(ContentConsumerApiInterface::class);
        $fields = $this->createStub(ContentFieldConsumerApiInterface::class);
        $images = $this->createStub(ImageAssignmentConsumerApiInterface::class);
        $consumer = new CategoryConsumerFacade($categories, $contents, $fields, $images);

        self::assertSame($categories, $consumer->categories());
        self::assertSame($contents, $consumer->contents());
        self::assertSame($fields, $consumer->contentFields());
        self::assertSame($images, $consumer->images());
    }

    /**
     * @param class-string $type
     * @param list<string> $methods
     */
    #[DataProvider('consumerSurfaceProvider')]
    public function testConsumerTypesExposeOnlyVisibleReads(string $type, array $methods): void
    {
        $public = array_map(
            static fn(ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass($type))->getMethods(ReflectionMethod::IS_PUBLIC),
        );

        self::assertSame($methods, array_values(array_diff($public, ['__construct'])));
        self::assertSame([], (new ReflectionClass($type))->getProperties(\ReflectionProperty::IS_PUBLIC));
    }

    /** @return iterable<string, array{class-string, list<string>}> */
    public static function consumerSurfaceProvider(): iterable
    {
        $accessors = ['categories', 'contents', 'contentFields', 'images'];
        $categoryReads = ['getById', 'listRootCategories', 'listChildren', 'paginateRootCategories', 'paginateChildren'];
        $listReads = ['listVisibleForCategory', 'paginateVisibleForCategory'];
        $surfaces = [
            [$accessors, [CategoryConsumerFacadeInterface::class, CategoryConsumerFacade::class]],
            [$categoryReads, [
                CategoryConsumerApiInterface::class, CategoryConsumerApi::class,
                CategoryConsumerServiceInterface::class, CategoryConsumerService::class,
            ]],
            [$listReads, [
                ContentConsumerApiInterface::class, ContentConsumerApi::class,
                ContentConsumerServiceInterface::class, ContentConsumerService::class,
                ContentFieldConsumerApiInterface::class, ContentFieldConsumerApi::class,
                ContentFieldConsumerServiceInterface::class, ContentFieldConsumerService::class,
                ImageAssignmentConsumerApiInterface::class, ImageAssignmentConsumerApi::class,
                ImageAssignmentConsumerServiceInterface::class, ImageAssignmentConsumerService::class,
            ]],
        ];
        foreach ($surfaces as [$methods, $types]) {
            foreach ($types as $type) {
                yield $type => [$type, $methods];
            }
        }
    }

    public function testManagementTypesNoLongerExposeConsumerReads(): void
    {
        $types = [
            CategoryApiInterface::class, CategoryApi::class, CategoryServiceInterface::class, CategoryService::class,
            ContentApiInterface::class, ContentApi::class, ContentServiceInterface::class, ContentService::class,
            ContentFieldApiInterface::class, ContentFieldApi::class,
            ContentFieldServiceInterface::class, ContentFieldService::class,
            ImageAssignmentApiInterface::class, ImageAssignmentApi::class,
            ImageAssignmentServiceInterface::class, ImageAssignmentService::class,
        ];
        $moved = [
            'getById', 'listRootCategories', 'listChildren', 'listVisibleForCategory',
            'paginateRootCategories', 'paginateChildren', 'paginateVisibleForCategory',
        ];

        foreach ($types as $type) {
            self::assertSame([], array_values(array_intersect($moved, $this->methodNames($type))), $type);
        }
    }

    public function testConsumerApisRouteEveryReadToTheirOwnServices(): void
    {
        $criteria = new CategoryVisibleListCriteriaDTO(5);
        $categories = new CategoryCollectionDTO([]);
        $timestamp = new DateTimeImmutable('2026-01-01 00:00:00 Africa/Cairo');
        $category = new CategoryDTO(
            id: 1,
            parentId: null,
            code: 'category',
            status: CategoryStatusEnum::ACTIVE,
            displayOrder: 1,
            createdAt: $timestamp,
            updatedAt: $timestamp,
            deletedAt: null,
        );
        $categoryService = $this->createMock(CategoryConsumerServiceInterface::class);
        $categoryService->expects(self::once())->method('getById')->with(1)->willReturn($category);
        $categoryService->expects(self::once())->method('listRootCategories')->with($criteria)->willReturn($categories);
        $categoryService->expects(self::once())->method('listChildren')->with(1, $criteria)->willReturn($categories);
        $categoryApi = new CategoryConsumerApi($categoryService);
        self::assertSame($category, $categoryApi->getById(1));
        self::assertSame($categories, $categoryApi->listRootCategories($criteria));
        self::assertSame($categories, $categoryApi->listChildren(1, $criteria));

        $contents = new CategoryContentCollectionDTO([]);
        $contentService = $this->createMock(ContentConsumerServiceInterface::class);
        $contentService->expects(self::once())->method('listVisibleForCategory')->with(1, $criteria)->willReturn($contents);
        self::assertSame($contents, (new ContentConsumerApi($contentService))->listVisibleForCategory(1, $criteria));

        $fields = new CategoryContentFieldCollectionDTO([]);
        $fieldScope = new CategoryContentFieldScopeDTO('en-US', 'web');
        $fieldService = $this->createMock(ContentFieldConsumerServiceInterface::class);
        $fieldService->expects(self::once())
            ->method('listVisibleForCategory')
            ->with(1, $fieldScope, $criteria)
            ->willReturn($fields);
        self::assertSame(
            $fields,
            (new ContentFieldConsumerApi($fieldService))->listVisibleForCategory(1, $fieldScope, $criteria),
        );

        $images = new CategoryImageAssignmentCollectionDTO([]);
        $imageScope = new CategoryImageAssignmentScopeDTO('en-US', 'web');
        $imageService = $this->createMock(ImageAssignmentConsumerServiceInterface::class);
        $imageService->expects(self::once())
            ->method('listVisibleForCategory')
            ->with(1, $imageScope, $criteria)
            ->willReturn($images);
        self::assertSame(
            $images,
            (new ImageAssignmentConsumerApi($imageService))->listVisibleForCategory(1, $imageScope, $criteria),
        );
    }

    public function testConsumerApisRouteEveryPageToTheirOwnServices(): void
    {
        $request = new PageRequest(page: 2, perPage: 5);
        $fieldScope = new CategoryContentFieldScopeDTO('en-US', 'web');
        $imageScope = new CategoryImageAssignmentScopeDTO('en-US', 'web');
        $roots = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'id', SortDirectionEnum::Asc);
        $children = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'id', SortDirectionEnum::Asc);
        $contents = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'id', SortDirectionEnum::Asc);
        $fields = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'id', SortDirectionEnum::Asc);
        $images = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'id', SortDirectionEnum::Asc);
        $categoryService = $this->createMock(CategoryConsumerServiceInterface::class);
        $categoryService->expects(self::once())->method('paginateRootCategories')->with($request)->willReturn($roots);
        $categoryService->expects(self::once())->method('paginateChildren')->with(1, $request)->willReturn($children);
        $contentService = $this->createMock(ContentConsumerServiceInterface::class);
        $contentService->expects(self::once())->method('paginateVisibleForCategory')->with(1, $request)->willReturn($contents);
        $fieldService = $this->createMock(ContentFieldConsumerServiceInterface::class);
        $fieldService->expects(self::once())->method('paginateVisibleForCategory')->with(1, $fieldScope, $request)->willReturn($fields);
        $imageService = $this->createMock(ImageAssignmentConsumerServiceInterface::class);
        $imageService->expects(self::once())->method('paginateVisibleForCategory')->with(1, $imageScope, $request)->willReturn($images);

        $categoryApi = new CategoryConsumerApi($categoryService);
        self::assertSame($roots, $categoryApi->paginateRootCategories($request));
        self::assertSame($children, $categoryApi->paginateChildren(1, $request));
        self::assertSame($contents, (new ContentConsumerApi($contentService))->paginateVisibleForCategory(1, $request));
        self::assertSame($fields, (new ContentFieldConsumerApi($fieldService))->paginateVisibleForCategory(1, $fieldScope, $request));
        self::assertSame($images, (new ImageAssignmentConsumerApi($imageService))->paginateVisibleForCategory(1, $imageScope, $request));
    }

    public function testImageAssignmentApiUsesWorkflowNames(): void
    {
        $methods = $this->methodNames(ImageAssignmentApiInterface::class);
        sort($methods);

        self::assertSame([
            'assign',
            'clearDefault',
            'getByIdForManagement',
            'listForManagement',
            'paginateForManagement',
            'remove',
            'reorder',
            'restore',
            'setDefault',
        ], $methods);
        self::assertNotContains('create', $methods);
        self::assertNotContains('softDelete', $methods);
        self::assertNotContains('updateDisplayOrder', $methods);
    }

    public function testFactoryIsFrameworkNeutralAndRequiresHostPrimitives(): void
    {
        $method = new ReflectionMethod(CategoryFactory::class, 'create');
        $parameters = $method->getParameters();

        self::assertSame(['pdo', 'clock'], array_map(
            static fn(\ReflectionParameter $parameter): string => $parameter->getName(),
            $parameters,
        ));
        self::assertInstanceOf(ReflectionNamedType::class, $parameters[0]->getType());
        self::assertSame(PDO::class, $parameters[0]->getType()->getName());
        self::assertInstanceOf(ReflectionNamedType::class, $parameters[1]->getType());
        self::assertSame(ClockInterface::class, $parameters[1]->getType()->getName());
        $returnType = $method->getReturnType();
        self::assertInstanceOf(ReflectionNamedType::class, $returnType);
        self::assertSame(CategoryFacadeInterface::class, $returnType->getName());
    }

    public function testDomainServicesDoNotExposeCrossDomainMutationMethodsOrLegacyApiClasses(): void
    {
        self::assertNotContains('createContent', $this->methodNames(CategoryServiceInterface::class));
        self::assertNotContains('createImageAssignment', $this->methodNames(CategoryServiceInterface::class));
        self::assertNotContains('createContentField', $this->methodNames(CategoryServiceInterface::class));
        self::assertNotContains('createImageRole', $this->methodNames(CategoryServiceInterface::class));
        self::assertFalse(class_exists('Maatify\\Category\\Api\\Service\\CategoryCommandService'));
        self::assertFalse(class_exists('Maatify\\Category\\Api\\Service\\CategoryQueryService'));
        self::assertFalse(class_exists('Maatify\\Category\\Api\\Service\\CategoryManagementQueryService'));
    }

    /**
     * @param class-string $interface
     * @return list<string>
     */
    private function methodNames(string $interface): array
    {
        return array_map(
            static fn(ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass($interface))->getMethods(),
        );
    }
}
