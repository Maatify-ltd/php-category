# Migrating from RC.2

RC.3 moves classes to namespaces that follow the package's
[source topology](../../CATEGORY_PACKAGE_REFERENCE.md#source-topology). The move
itself does not change short class names, methods, the database schema, or stored
data. There are no aliases for the old names.

This guide covers the [Composer requirements](#update-the-composer-requirements), the
move, and the new location of the [consumer reads](#move-the-consumer-reads). RC.3 has other breaking changes, listed
in the [changelog](../../CHANGELOG.md), and RC.2 installations must also apply the
[Content schema upgrade](../../schema/README.md#upgrade-an-existing-category-content-schema).

Both columns omit the `Maatify\Category\` prefix. Names that are not listed keep
their RC.2 namespace, including `Factory\CategoryFactory` and
`Facade\CategoryFacade`.

## Update the Composer requirements

The RC.2 installation command added `maatify/php-persistence:1.0.0-rc.1@RC` to your
project, which conflicts with RC.3. After RC.3 is published on Packagist, remove that
requirement without an update, then require RC.3 with its dependencies:

```bash
composer remove --no-update maatify/php-persistence
composer require --with-all-dependencies maatify/php-category:1.0.0-rc.3
```

If your own code uses Persistence classes, also run
`composer require maatify/php-persistence:^1.1`.

## Update a Host

1. Replace the old names in `use` statements, type declarations, and `catch`
   blocks.
2. Replace old names stored as strings, such as container service IDs and
   configuration values.
3. Discard or convert values stored with PHP `serialize()` that contain these
   classes. PHP cannot load them under the old names. JSON output is unchanged.
4. Run `composer dump-autoload` and static analysis to find remaining old names.

## Move the consumer reads

The reads that return only visible records move to a separate read-only facade. Their
parameters, results, and exceptions do not change. The old methods no longer exist.

| RC.2 call | New call |
|---|---|
| `categories()->getById()` | `consumer()->categories()->getById()` |
| `categories()->listRootCategories()` | `consumer()->categories()->listRootCategories()` |
| `categories()->listChildren()` | `consumer()->categories()->listChildren()` |
| `contents()->listVisibleForCategory()` | `consumer()->contents()->listVisibleForCategory()` |
| `contentFields()->listVisibleForCategory()` | `consumer()->contentFields()->listVisibleForCategory()` |
| `images()->listVisibleForCategory()` | `consumer()->images()->listVisibleForCategory()` |

Do not replace these calls with management reads, which do not apply the visibility
rules. Mutations and management reads keep their calls.

Code that receives a single Domain API or service and calls one of these methods must
receive the matching consumer contract instead, such as `CategoryConsumerApiInterface`
in place of `CategoryApiInterface`.

A Host that implements the contracts or constructs the classes itself, without
`CategoryFactory`, must also make these changes:

- Implementations of `CategoryFacadeInterface` add `consumer()`.
- Implementations of the four API and four service contracts can drop the moved
  methods, which are no longer part of them.
- The `CategoryService`, `ContentService`, `ContentFieldService`, and
  `ImageAssignmentService` constructors no longer take the visible read port. Pass it
  to the matching `*ConsumerService`.
- Implementations of the four visible read ports, such as `CategoryReadQueryInterface`,
  add the paginated methods.
- The `CategoryFacade` constructor takes a `CategoryConsumerFacadeInterface` as its last
  argument.

The [Package Reference](../../CATEGORY_PACKAGE_REFERENCE.md#public-contracts-and-method-signatures)
lists every signature.

## Check JSON Content Field values

The create and full update Commands now reject JSON beyond the
[storage limits](../../CATEGORY_PACKAGE_REFERENCE.md#json-value-checks) when they are
constructed. `updateValue()` rejects it before the write. A Host that builds Commands
from external input must handle `CategoryInvalidArgumentException` there instead of
expecting a later `PDOException`. Stored values stay readable, and no data change is
needed.

## Renamed classes

| RC.2 name | New name |
|---|---|
| `Api\CategoryApi` | `Category\Facade\CategoryApi` |
| `Api\CategoryApiInterface` | `Category\Facade\CategoryApiInterface` |
| `Contract\CategoryCommandRepositoryInterface` | `Category\Repository\CategoryCommandRepositoryInterface` |
| `Contract\CategoryServiceInterface` | `Category\Service\CategoryServiceInterface` |
| `Exception\CategoryNotFoundException` | `Category\Exception\CategoryNotFoundException` |
| `Hierarchy\Command\MoveCategoryCommand` | `Category\Hierarchy\Command\MoveCategoryCommand` |
| `Hierarchy\Exception\CategoryCycleException` | `Category\Hierarchy\Exception\CategoryCycleException` |
| `Infrastructure\PdoCategoryCommandRepository` | `Category\Repository\Pdo\PdoCategoryCommandRepository` |
| `Lifecycle\Command\CreateCategoryCommand` | `Category\Lifecycle\Command\CreateCategoryCommand` |
| `Lifecycle\Command\RestoreCategoryCommand` | `Category\Lifecycle\Command\RestoreCategoryCommand` |
| `Lifecycle\Command\SoftDeleteCategoryCommand` | `Category\Lifecycle\Command\SoftDeleteCategoryCommand` |
| `Lifecycle\Command\UpdateCategoryStatusCommand` | `Category\Lifecycle\Command\UpdateCategoryStatusCommand` |
| `Lifecycle\Enum\CategoryStatusEnum` | `Category\Lifecycle\Enum\CategoryStatusEnum` |
| `Lifecycle\Exception\CategoryCodeAlreadyExistsException` | `Category\Lifecycle\Exception\CategoryCodeAlreadyExistsException` |
| `Lifecycle\Exception\CategoryHasNonDeletedChildrenException` | `Category\Lifecycle\Exception\CategoryHasNonDeletedChildrenException` |
| `Ordering\Command\UpdateCategoryDisplayOrderCommand` | `Category\Ordering\Command\UpdateCategoryDisplayOrderCommand` |
| `Query\Contract\CategoryManagementReadQueryInterface` | `Category\Query\Management\Repository\CategoryManagementReadQueryInterface` |
| `Query\Contract\CategoryQueryReaderInterface` | `Category\Query\Repository\CategoryQueryReaderInterface` |
| `Query\Contract\CategoryReadQueryInterface` | `Category\Query\Consumer\Repository\CategoryReadQueryInterface` |
| `Query\DTO\CategoryCollectionDTO` | `Category\Query\DTO\CategoryCollectionDTO` |
| `Query\DTO\CategoryDTO` | `Category\Query\DTO\CategoryDTO` |
| `Query\DTO\CategoryListCriteriaDTO` | `Category\Query\Management\Criteria\CategoryListCriteriaDTO` |
| `Query\DTO\CategoryVisibleListCriteriaDTO` | `Common\Criteria\CategoryVisibleListCriteriaDTO` |
| `Query\Infrastructure\PdoCategoryManagementReadQuery` | `Category\Query\Management\Repository\Pdo\PdoCategoryManagementReadQuery` |
| `Query\Infrastructure\PdoCategoryQueryReader` | `Category\Query\Repository\Pdo\PdoCategoryQueryReader` |
| `Query\Infrastructure\PdoCategoryReadQuery` | `Category\Query\Consumer\Repository\Pdo\PdoCategoryReadQuery` |
| `Service\CategoryService` | `Category\Service\CategoryService` |
| `Common\Infrastructure\PdoCategoryOrderingScope` | `Common\Repository\Pdo\PdoCategoryOrderingScope` |
| `Common\Infrastructure\PdoReadQuerySupport` | `Common\Repository\Pdo\PdoReadQuerySupport` |
| `Content\Api\ContentApi` | `Content\Facade\ContentApi` |
| `Content\Api\Contract\ContentApiInterface` | `Content\Facade\ContentApiInterface` |
| `Content\Contract\CategoryContentCommandRepositoryInterface` | `Content\Repository\CategoryContentCommandRepositoryInterface` |
| `Content\Contract\ContentServiceInterface` | `Content\Service\ContentServiceInterface` |
| `Content\Infrastructure\PdoCategoryContentCommandRepository` | `Content\Repository\Pdo\PdoCategoryContentCommandRepository` |
| `Content\Query\Contract\CategoryContentManagementReadQueryInterface` | `Content\Query\Management\Repository\CategoryContentManagementReadQueryInterface` |
| `Content\Query\Contract\CategoryContentQueryReaderInterface` | `Content\Query\Repository\CategoryContentQueryReaderInterface` |
| `Content\Query\Contract\CategoryContentReadQueryInterface` | `Content\Query\Consumer\Repository\CategoryContentReadQueryInterface` |
| `Content\Query\DTO\CategoryContentListCriteriaDTO` | `Content\Query\Management\Criteria\CategoryContentListCriteriaDTO` |
| `Content\Query\Infrastructure\PdoCategoryContentManagementReadQuery` | `Content\Query\Management\Repository\Pdo\PdoCategoryContentManagementReadQuery` |
| `Content\Query\Infrastructure\PdoCategoryContentQueryReader` | `Content\Query\Repository\Pdo\PdoCategoryContentQueryReader` |
| `Content\Query\Infrastructure\PdoCategoryContentReadQuery` | `Content\Query\Consumer\Repository\Pdo\PdoCategoryContentReadQuery` |
| `ContentField\Api\ContentFieldApi` | `ContentField\Facade\ContentFieldApi` |
| `ContentField\Api\Contract\ContentFieldApiInterface` | `ContentField\Facade\ContentFieldApiInterface` |
| `ContentField\CategoryContentFieldFormatEnum` | `ContentField\Enum\CategoryContentFieldFormatEnum` |
| `ContentField\CategoryContentFieldScopeDTO` | `ContentField\DTO\CategoryContentFieldScopeDTO` |
| `ContentField\Contract\CategoryContentFieldCommandRepositoryInterface` | `ContentField\Repository\CategoryContentFieldCommandRepositoryInterface` |
| `ContentField\Contract\ContentFieldServiceInterface` | `ContentField\Service\ContentFieldServiceInterface` |
| `ContentField\Infrastructure\PdoCategoryContentFieldCommandRepository` | `ContentField\Repository\Pdo\PdoCategoryContentFieldCommandRepository` |
| `ContentField\Query\Contract\CategoryContentFieldManagementReadQueryInterface` | `ContentField\Query\Management\Repository\CategoryContentFieldManagementReadQueryInterface` |
| `ContentField\Query\Contract\CategoryContentFieldQueryReaderInterface` | `ContentField\Query\Repository\CategoryContentFieldQueryReaderInterface` |
| `ContentField\Query\Contract\CategoryContentFieldReadQueryInterface` | `ContentField\Query\Consumer\Repository\CategoryContentFieldReadQueryInterface` |
| `ContentField\Query\DTO\CategoryContentFieldListCriteriaDTO` | `ContentField\Query\Management\Criteria\CategoryContentFieldListCriteriaDTO` |
| `ContentField\Query\Infrastructure\PdoCategoryContentFieldManagementReadQuery` | `ContentField\Query\Management\Repository\Pdo\PdoCategoryContentFieldManagementReadQuery` |
| `ContentField\Query\Infrastructure\PdoCategoryContentFieldQueryReader` | `ContentField\Query\Repository\Pdo\PdoCategoryContentFieldQueryReader` |
| `ContentField\Query\Infrastructure\PdoCategoryContentFieldReadQuery` | `ContentField\Query\Consumer\Repository\Pdo\PdoCategoryContentFieldReadQuery` |
| `Facade\Contract\CategoryFacadeInterface` | `Facade\CategoryFacadeInterface` |
| `ImageAssignment\Api\Contract\ImageAssignmentApiInterface` | `ImageAssignment\Facade\ImageAssignmentApiInterface` |
| `ImageAssignment\Api\ImageAssignmentApi` | `ImageAssignment\Facade\ImageAssignmentApi` |
| `ImageAssignment\CategoryImageAssignmentScopeDTO` | `ImageAssignment\DTO\CategoryImageAssignmentScopeDTO` |
| `ImageAssignment\Contract\CategoryImageAssignmentCommandRepositoryInterface` | `ImageAssignment\Repository\CategoryImageAssignmentCommandRepositoryInterface` |
| `ImageAssignment\Contract\ImageAssignmentServiceInterface` | `ImageAssignment\Service\ImageAssignmentServiceInterface` |
| `ImageAssignment\Infrastructure\PdoCategoryImageAssignmentCommandRepository` | `ImageAssignment\Repository\Pdo\PdoCategoryImageAssignmentCommandRepository` |
| `ImageAssignment\Query\Contract\CategoryImageAssignmentManagementReadQueryInterface` | `ImageAssignment\Query\Management\Repository\CategoryImageAssignmentManagementReadQueryInterface` |
| `ImageAssignment\Query\Contract\CategoryImageAssignmentQueryReaderInterface` | `ImageAssignment\Query\Repository\CategoryImageAssignmentQueryReaderInterface` |
| `ImageAssignment\Query\Contract\CategoryImageAssignmentReadQueryInterface` | `ImageAssignment\Query\Consumer\Repository\CategoryImageAssignmentReadQueryInterface` |
| `ImageAssignment\Query\DTO\CategoryImageAssignmentListCriteriaDTO` | `ImageAssignment\Query\Management\Criteria\CategoryImageAssignmentListCriteriaDTO` |
| `ImageAssignment\Query\DTO\CategoryImageAssignmentRoleFilterDTO` | `ImageAssignment\Query\Management\Criteria\CategoryImageAssignmentRoleFilterDTO` |
| `ImageAssignment\Query\Enum\CategoryImageAssignmentRoleFilterModeEnum` | `ImageAssignment\Query\Management\Enum\CategoryImageAssignmentRoleFilterModeEnum` |
| `ImageAssignment\Query\Infrastructure\PdoCategoryImageAssignmentManagementReadQuery` | `ImageAssignment\Query\Management\Repository\Pdo\PdoCategoryImageAssignmentManagementReadQuery` |
| `ImageAssignment\Query\Infrastructure\PdoCategoryImageAssignmentQueryReader` | `ImageAssignment\Query\Repository\Pdo\PdoCategoryImageAssignmentQueryReader` |
| `ImageAssignment\Query\Infrastructure\PdoCategoryImageAssignmentReadQuery` | `ImageAssignment\Query\Consumer\Repository\Pdo\PdoCategoryImageAssignmentReadQuery` |
| `ImageRole\Api\Contract\ImageRoleApiInterface` | `ImageRole\Facade\ImageRoleApiInterface` |
| `ImageRole\Api\ImageRoleApi` | `ImageRole\Facade\ImageRoleApi` |
| `ImageRole\CategoryImageRoleDTO` | `ImageRole\Query\DTO\CategoryImageRoleDTO` |
| `ImageRole\Contract\CategoryImageRoleCommandRepositoryInterface` | `ImageRole\Repository\CategoryImageRoleCommandRepositoryInterface` |
| `ImageRole\Contract\ImageRoleServiceInterface` | `ImageRole\Service\ImageRoleServiceInterface` |
| `ImageRole\Infrastructure\PdoCategoryImageRoleCommandRepository` | `ImageRole\Repository\Pdo\PdoCategoryImageRoleCommandRepository` |
| `ImageRole\Query\Contract\CategoryImageRoleManagementReadQueryInterface` | `ImageRole\Query\Repository\CategoryImageRoleManagementReadQueryInterface` |
| `ImageRole\Query\Contract\CategoryImageRoleQueryReaderInterface` | `ImageRole\Query\Repository\CategoryImageRoleQueryReaderInterface` |
| `ImageRole\Query\DTO\CategoryImageRoleListCriteriaDTO` | `ImageRole\Query\Criteria\CategoryImageRoleListCriteriaDTO` |
| `ImageRole\Query\Infrastructure\PdoCategoryImageRoleManagementReadQuery` | `ImageRole\Query\Repository\Pdo\PdoCategoryImageRoleManagementReadQuery` |
| `ImageRole\Query\Infrastructure\PdoCategoryImageRoleQueryReader` | `ImageRole\Query\Repository\Pdo\PdoCategoryImageRoleQueryReader` |
