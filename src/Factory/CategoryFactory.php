<?php

declare(strict_types=1);

namespace Maatify\Category\Factory;

use Closure;
use Maatify\Category\Category\Facade\CategoryApi;
use Maatify\Category\Common\Exception\CategoryInvalidArgumentException;
use Maatify\Category\Content\Facade\ContentApi;
use Maatify\Category\Content\Repository\Pdo\PdoCategoryContentCommandRepository;
use Maatify\Category\Content\Query\Management\Repository\Pdo\PdoCategoryContentManagementReadQuery;
use Maatify\Category\Content\Query\Repository\Pdo\PdoCategoryContentQueryReader;
use Maatify\Category\Content\Query\Consumer\Repository\Pdo\PdoCategoryContentReadQuery;
use Maatify\Category\Content\Service\ContentService;
use Maatify\Category\ContentField\Facade\ContentFieldApi;
use Maatify\Category\ContentField\Repository\Pdo\PdoCategoryContentFieldCommandRepository;
use Maatify\Category\ContentField\Query\Management\Repository\Pdo\PdoCategoryContentFieldManagementReadQuery;
use Maatify\Category\ContentField\Query\Repository\Pdo\PdoCategoryContentFieldQueryReader;
use Maatify\Category\ContentField\Query\Consumer\Repository\Pdo\PdoCategoryContentFieldReadQuery;
use Maatify\Category\ContentField\Service\ContentFieldService;
use Maatify\Category\Facade\CategoryConsumerFacade;
use Maatify\Category\Category\Query\Consumer\Facade\CategoryConsumerApi;
use Maatify\Category\Category\Query\Consumer\Service\CategoryConsumerService;
use Maatify\Category\Content\Query\Consumer\Facade\ContentConsumerApi;
use Maatify\Category\Content\Query\Consumer\Service\ContentConsumerService;
use Maatify\Category\ContentField\Query\Consumer\Facade\ContentFieldConsumerApi;
use Maatify\Category\ContentField\Query\Consumer\Service\ContentFieldConsumerService;
use Maatify\Category\ImageAssignment\Query\Consumer\Facade\ImageAssignmentConsumerApi;
use Maatify\Category\ImageAssignment\Query\Consumer\Service\ImageAssignmentConsumerService;
use Maatify\Category\Facade\CategoryFacade;
use Maatify\Category\Facade\CategoryFacadeInterface;
use Maatify\Category\ImageAssignment\Facade\ImageAssignmentApi;
use Maatify\Category\ImageAssignment\Repository\Pdo\PdoCategoryImageAssignmentCommandRepository;
use Maatify\Category\ImageAssignment\Query\Management\Repository\Pdo\PdoCategoryImageAssignmentManagementReadQuery;
use Maatify\Category\ImageAssignment\Query\Repository\Pdo\PdoCategoryImageAssignmentQueryReader;
use Maatify\Category\ImageAssignment\Query\Consumer\Repository\Pdo\PdoCategoryImageAssignmentReadQuery;
use Maatify\Category\ImageAssignment\Service\ImageAssignmentService;
use Maatify\Category\ImageRole\Facade\ImageRoleApi;
use Maatify\Category\ImageRole\Repository\Pdo\PdoCategoryImageRoleCommandRepository;
use Maatify\Category\ImageRole\Query\Repository\Pdo\PdoCategoryImageRoleManagementReadQuery;
use Maatify\Category\ImageRole\Query\Repository\Pdo\PdoCategoryImageRoleQueryReader;
use Maatify\Category\ImageRole\Service\ImageRoleService;
use Maatify\Category\Category\Repository\Pdo\PdoCategoryCommandRepository;
use Maatify\Category\Category\Query\Management\Repository\Pdo\PdoCategoryManagementReadQuery;
use Maatify\Category\Category\Query\Repository\Pdo\PdoCategoryQueryReader;
use Maatify\Category\Category\Query\Consumer\Repository\Pdo\PdoCategoryReadQuery;
use Maatify\Category\Category\Service\CategoryService;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use Maatify\PhpPersistence\Transaction\Repository\PdoTransactionRunner;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Builds all package-owned adapters and Domain APIs from Host primitives. */
final class CategoryFactory
{
    private function __construct() {}

    /**
     * Composes all Domain APIs with the same Host PDO and Clock.
     *
     * The Host supplies an installed schema and retains ownership of its connection
     * and any already-open transaction. Composition does not open a connection or
     * mutate storage.
     */
    public static function create(PDO $pdo, ClockInterface $clock): CategoryFacadeInterface
    {
        return self::compose($pdo, $clock, null);
    }

    /**
     * Configures a lazy non-locking lookup for Host transactions with an older snapshot.
     *
     * Image Assignment defaults use it to find their scope. Restores of a Category,
     * Content Field, or Image Assignment use it to find the latest committed
     * parent or owner, which they try to lock first. This does not guarantee the lock order.
     *
     * The Host provides a dedicated MySQL PDO to the same primary and schema,
     * with autocommit and exception mode enabled. All writes and locking reads
     * use the original Host PDO.
     *
     * @param callable(): PDO $openScopeLookup Opens the lookup on first use inside a Host transaction.
     */
    public static function forHost(PDO $pdo, ClockInterface $clock, callable $openScopeLookup): CategoryFacadeInterface
    {
        $lookup = null;
        $scopeLookup = static function () use ($pdo, $openScopeLookup, &$lookup): PDO {
            if ($lookup === null) {
                $candidate = $openScopeLookup();
                self::validateScopeLookup($pdo, $candidate);
                $lookup = $candidate;
            }

            return $lookup;
        };

        return self::compose($pdo, $clock, $scopeLookup);
    }

    /** @param (Closure(): PDO)|null $scopeLookup */
    private static function compose(PDO $pdo, ClockInterface $clock, ?Closure $scopeLookup): CategoryFacadeInterface
    {
        $transaction = new PdoTransactionRunner($pdo);
        $ordering = new ScopedOrderingManager();
        $queryReader = new PdoCategoryQueryReader($pdo, $clock, $scopeLookup);
        $visibleReader = new PdoCategoryReadQuery($pdo, $clock);
        $managementReader = new PdoCategoryManagementReadQuery($pdo, $clock);
        $contentQueryReader = new PdoCategoryContentQueryReader($pdo, $clock);
        $contentVisibleReader = new PdoCategoryContentReadQuery($pdo, $clock);
        $contentManagementReader = new PdoCategoryContentManagementReadQuery($pdo, $clock);
        $contentFieldQueryReader = new PdoCategoryContentFieldQueryReader($pdo, $clock, $scopeLookup);
        $contentFieldVisibleReader = new PdoCategoryContentFieldReadQuery($pdo, $clock);
        $contentFieldManagementReader = new PdoCategoryContentFieldManagementReadQuery($pdo, $clock);
        $imageRoleQueryReader = new PdoCategoryImageRoleQueryReader($pdo, $clock);
        $imageRoleManagementReader = new PdoCategoryImageRoleManagementReadQuery($pdo, $clock);
        $imageAssignmentQueryReader = new PdoCategoryImageAssignmentQueryReader($pdo, $clock, $scopeLookup);
        $imageAssignmentVisibleReader = new PdoCategoryImageAssignmentReadQuery($pdo, $clock);
        $imageAssignmentManagementReader = new PdoCategoryImageAssignmentManagementReadQuery($pdo, $clock);

        return new CategoryFacade(
            new CategoryApi(new CategoryService(
                new PdoCategoryCommandRepository($pdo, $ordering),
                $queryReader,
                $managementReader,
                $transaction,
                $clock,
            )),
            new ContentApi(new ContentService(
                new PdoCategoryContentCommandRepository($pdo),
                $queryReader,
                $contentQueryReader,
                $contentManagementReader,
                $transaction,
                $clock,
            )),
            new ContentFieldApi(new ContentFieldService(
                new PdoCategoryContentFieldCommandRepository($pdo, $ordering),
                $queryReader,
                $contentFieldQueryReader,
                $contentFieldManagementReader,
                $transaction,
                $clock,
            )),
            new ImageRoleApi(new ImageRoleService(
                new PdoCategoryImageRoleCommandRepository($pdo),
                $imageRoleQueryReader,
                $imageRoleManagementReader,
                $transaction,
                $clock,
            )),
            new ImageAssignmentApi(new ImageAssignmentService(
                new PdoCategoryImageAssignmentCommandRepository($pdo, $ordering, $scopeLookup),
                $queryReader,
                $imageRoleQueryReader,
                $imageAssignmentQueryReader,
                $imageAssignmentManagementReader,
                $transaction,
                $clock,
            )),
            new CategoryConsumerFacade(
                new CategoryConsumerApi(new CategoryConsumerService($visibleReader)),
                new ContentConsumerApi(new ContentConsumerService($contentVisibleReader)),
                new ContentFieldConsumerApi(new ContentFieldConsumerService($contentFieldVisibleReader)),
                new ImageAssignmentConsumerApi(new ImageAssignmentConsumerService($imageAssignmentVisibleReader)),
            ),
        );
    }

    private static function validateScopeLookup(PDO $pdo, PDO $lookup): void
    {
        if ($lookup === $pdo || $lookup->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $lookup->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $lookup->inTransaction()
            || !(bool) $lookup->getAttribute(PDO::ATTR_AUTOCOMMIT)
        ) {
            throw new CategoryInvalidArgumentException(
                'The scope lookup requires a separate MySQL connection in autocommit and exception mode.',
            );
        }

        $hostDatabase = self::databaseIdentity($pdo);
        if ($hostDatabase === null || self::databaseIdentity($lookup) !== $hostDatabase) {
            throw new CategoryInvalidArgumentException('The scope lookup must use the same MySQL server and selected schema as the Host.');
        }
    }

    private static function databaseIdentity(PDO $pdo): ?string
    {
        $statement = $pdo->query("SELECT CONCAT(@@server_uuid, ':', DATABASE())");
        $identity = $statement === false ? null : $statement->fetchColumn();

        return is_string($identity) && $identity !== '' ? $identity : null;
    }
}
