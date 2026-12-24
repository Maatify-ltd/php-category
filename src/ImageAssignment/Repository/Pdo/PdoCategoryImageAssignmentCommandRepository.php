<?php

declare(strict_types=1);

namespace Maatify\Category\ImageAssignment\Repository\Pdo;

use Closure;
use DateTimeImmutable;
use Maatify\Category\ImageAssignment\Default\Command\ClearCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Assignment\Command\CreateCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\RestoreCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Lifecycle\Command\SoftDeleteCategoryImageAssignmentCommand;
use Maatify\Category\ImageAssignment\Default\Command\SetCategoryImageAssignmentDefaultCommand;
use Maatify\Category\ImageAssignment\Ordering\Command\UpdateCategoryImageAssignmentDisplayOrderCommand;
use Maatify\Category\ImageAssignment\Repository\CategoryImageAssignmentCommandRepositoryInterface;
use Maatify\Category\ImageAssignment\Assignment\Exception\CategoryImageAssignmentAlreadyExistsException;
use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Common\Repository\Pdo\PdoCategoryOrderingScope;
use Maatify\Category\Common\Repository\Pdo\PdoCategoryRestoredPosition;
use Maatify\Category\Common\Repository\Pdo\PdoStorageInteger;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use PDO;
use PDOException;

/** PDO write adapter for Category-owned Image Assignment references. */
final readonly class PdoCategoryImageAssignmentCommandRepository implements CategoryImageAssignmentCommandRepositoryInterface
{
    private const ASSIGNMENT_TABLE = 'maa_category_category_image_assignments';

    /** @param (Closure(): PDO)|null $scopeLookup */
    public function __construct(
        private PDO $pdo,
        private ScopedOrderingManager $orderingManager,
        private ?Closure $scopeLookup = null,
    ) {}

    /** {@inheritDoc} */
    public function create(CreateCategoryImageAssignmentCommand $command, DateTimeImmutable $occurredAt): int
    {
        $orderingScope = PdoCategoryOrderingScope::forValues(
            $this->pdo,
            $command->categoryId,
            $command->languageCode,
            $command->platform,
            $command->roleId,
        );
        $this->lockCreationScope($orderingScope);
        $orderingConfig = $this->orderingConfig();
        $displayOrder = $this->pdo->inTransaction()
            ? $this->orderingManager->getNextPositionForUpdate($this->pdo, $orderingConfig, $orderingScope)
            : $this->orderingManager->getNextPosition($this->pdo, $orderingConfig, $orderingScope);

        $statement = $this->pdo->prepare(
            'INSERT INTO `' . self::ASSIGNMENT_TABLE . '` '
            . '(`category_id`, `media_asset_id`, `language_code`, `platform`, '
            . '`role_id`, '
            . '`display_order`, `created_at`, `updated_at`, `deleted_at`) '
            . 'VALUES (:category_id, :media_asset_id, :language_code, :platform, '
            . ':role_id, '
            . ':display_order, :created_at, :updated_at, NULL)',
        );
        $timestamp = $this->formatTimestamp($occurredAt);
        try {
            $statement->execute([
                'category_id' => $command->categoryId,
                'media_asset_id' => $command->mediaAssetId,
                'language_code' => $command->languageCode,
                'platform' => $command->platform,
                'role_id' => $command->roleId,
                'display_order' => $displayOrder,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        } catch (PDOException $exception) {
            $driverCode = $exception->errorInfo[1] ?? null;
            if ((is_int($driverCode) || is_string($driverCode)) && (int) $driverCode === 1062) {
                throw CategoryImageAssignmentAlreadyExistsException::withIdentity(
                    $command->categoryId,
                    $command->mediaAssetId,
                    $command->languageCode,
                    $command->platform,
                    $exception,
                    $command->roleId,
                );
            }

            throw $exception;
        }

        $id = PdoStorageInteger::parse($this->pdo->lastInsertId());
        if ($id === null || $id < 1) {
            throw CategoryPersistenceException::invalidImageAssignmentAutoIncrementIdentity();
        }

        return $id;
    }

    /** {@inheritDoc} */
    public function updateDisplayOrder(
        UpdateCategoryImageAssignmentDisplayOrderCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $orderingScope = $this->readActiveOrderingScope($this->pdo, $command->assignmentId, $this->pdo->inTransaction());
        if ($orderingScope === false) {
            return false;
        }

        $moved = $this->orderingManager->moveWithinScope(
            $this->pdo,
            $this->orderingConfig(),
            $orderingScope,
            $command->assignmentId,
            $command->displayOrder,
            $this->formatTimestamp($occurredAt),
        );
        if (!$moved && $this->readActiveOrderingScope($this->pdo, $command->assignmentId, $this->pdo->inTransaction()) !== false) {
            throw CategoryPersistenceException::queryFailed('Category Image Assignment display order');
        }

        return $moved;
    }

    /** {@inheritDoc} */
    public function setDefault(
        SetCategoryImageAssignmentDefaultCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $orderingScope = $this->defaultOrderingScope($command->assignmentId);
        if ($orderingScope === false) {
            return false;
        }

        $this->lockDefaultScope($orderingScope);
        if (!$this->lockActiveAssignmentInScope($command->assignmentId, $orderingScope)) {
            return false;
        }

        $timestamp = $this->formatTimestamp($occurredAt);
        $clearStatement = $this->pdo->prepare(
            'UPDATE `' . self::ASSIGNMENT_TABLE . '` '
            . 'SET `is_default` = :clear_default, `updated_at` = :clear_updated_at '
            . 'WHERE `ordering_scope` = :clear_scope AND `deleted_at` IS NULL '
            . 'AND `is_default` = 1',
        );
        $clearStatement->execute([
            'clear_default' => 0,
            'clear_updated_at' => $timestamp,
            'clear_scope' => $orderingScope,
        ]);

        $setStatement = $this->pdo->prepare(
            'UPDATE `' . self::ASSIGNMENT_TABLE . '` '
            . 'SET `is_default` = :set_default, `updated_at` = :set_updated_at '
            . 'WHERE `id` = :set_id AND `deleted_at` IS NULL',
        );
        $setStatement->execute([
            'set_default' => 1,
            'set_updated_at' => $timestamp,
            'set_id' => $command->assignmentId,
        ]);

        return true;
    }

    /** {@inheritDoc} */
    public function clearDefault(
        ClearCategoryImageAssignmentDefaultCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $orderingScope = $this->defaultOrderingScope($command->assignmentId);
        if ($orderingScope === false) {
            return false;
        }

        $this->lockDefaultScope($orderingScope);
        if (!$this->lockActiveAssignmentInScope($command->assignmentId, $orderingScope)) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'UPDATE `' . self::ASSIGNMENT_TABLE . '` '
            . 'SET `is_default` = :clear_default, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL AND `is_default` = 1',
        );
        $statement->execute([
            'clear_default' => 0,
            'updated_at' => $this->formatTimestamp($occurredAt),
            'id' => $command->assignmentId,
        ]);

        return true;
    }

    /** {@inheritDoc} */
    public function softDelete(
        SoftDeleteCategoryImageAssignmentCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE `' . self::ASSIGNMENT_TABLE . '` '
            . 'SET `deleted_at` = :deleted_at, `is_default` = :is_default, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL',
        );
        $timestamp = $this->formatTimestamp($occurredAt);
        $statement->execute([
            'deleted_at' => $timestamp,
            'is_default' => 0,
            'updated_at' => $timestamp,
            'id' => $command->assignmentId,
        ]);

        return $statement->rowCount() > 0;
    }

    /** {@inheritDoc} */
    public function restore(
        RestoreCategoryImageAssignmentCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $displayOrder = PdoCategoryRestoredPosition::resolve(
            $this->pdo,
            $this->orderingManager,
            $this->orderingConfig(),
            $command->assignmentId,
        );
        if ($displayOrder === false) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'UPDATE `' . self::ASSIGNMENT_TABLE . '` '
            . 'SET `deleted_at` = NULL, `display_order` = :display_order, `is_default` = :is_default, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NOT NULL',
        );
        $statement->execute([
            'display_order' => $displayOrder,
            'updated_at' => $this->formatTimestamp($occurredAt),
            'is_default' => 0,
            'id' => $command->assignmentId,
        ]);

        return $statement->rowCount() > 0;
    }

    /** Reads the immutable scope before taking any default-mutation lock. */
    private function defaultOrderingScope(int $assignmentId): string|false
    {
        $scope = $this->readActiveOrderingScope($this->pdo, $assignmentId);
        if ($scope !== false || $this->scopeLookup === null) {
            return $scope;
        }

        // The Host read sees its own writes. A separate autocommit read can see
        // rows committed after the Host snapshot without acquiring a target lock.
        return $this->readActiveOrderingScope(($this->scopeLookup)(), $assignmentId);
    }

    /** Returns the stored scope, or false if the assignment has no non-deleted row. */
    private function readActiveOrderingScope(PDO $pdo, int $assignmentId, bool $forUpdate = false): string|false
    {
        $statement = $pdo->prepare(
            'SELECT `ordering_scope` FROM `' . self::ASSIGNMENT_TABLE . '` '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''),
        );
        $statement->execute(['id' => $assignmentId]);
        $value = $statement->fetchColumn();

        if ($value === false) {
            return false;
        }
        if (!is_string($value)) {
            throw CategoryPersistenceException::unexpectedColumnType('ordering_scope');
        }

        return $value;
    }

    private function lockDefaultScope(string $orderingScope): void
    {
        $statement = $this->pdo->prepare(
            'SELECT `id` FROM `' . self::ASSIGNMENT_TABLE . '` '
            . 'WHERE `ordering_scope` = :ordering_scope FOR UPDATE',
        );
        $statement->execute(['ordering_scope' => $orderingScope]);
    }

    private function lockActiveAssignmentInScope(int $assignmentId, string $orderingScope): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT `ordering_scope` FROM `' . self::ASSIGNMENT_TABLE . '` '
            . 'WHERE `id` = :assignment_id AND `deleted_at` IS NULL LIMIT 1 FOR UPDATE',
        );
        $statement->execute(['assignment_id' => $assignmentId]);
        $value = $statement->fetchColumn();

        if ($value === false) {
            return false;
        }
        if (!is_string($value)) {
            throw CategoryPersistenceException::unexpectedColumnType('ordering_scope');
        }

        return $value === $orderingScope;
    }

    /** The service owns the transaction around this lock and insert. */
    private function lockCreationScope(string $orderingScope): void
    {
        $statement = $this->pdo->prepare(
            'SELECT `id` FROM `' . self::ASSIGNMENT_TABLE . '` '
            . 'WHERE `ordering_scope` = :ordering_scope FOR UPDATE',
        );
        $statement->execute(['ordering_scope' => $orderingScope]);
    }

    private function orderingConfig(): ScopedOrderingConfig
    {
        return new ScopedOrderingConfig(
            table: self::ASSIGNMENT_TABLE,
            scopeColumn: 'ordering_scope',
            idColumn: 'id',
            orderColumn: 'display_order',
            deletedAtColumn: 'deleted_at',
            nullableScope: false,
            updatedAtColumn: 'updated_at',
        );
    }

    private function formatTimestamp(DateTimeImmutable $occurredAt): string
    {
        return $occurredAt->format('Y-m-d H:i:s');
    }
}
