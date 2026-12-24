<?php

declare(strict_types=1);

namespace Maatify\Category\Category\Repository\Pdo;

use DateTimeImmutable;
use Maatify\Category\Category\Repository\CategoryCommandRepositoryInterface;
use Maatify\Category\Category\Lifecycle\Command\CreateCategoryCommand;
use Maatify\Category\Category\Hierarchy\Command\MoveCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\RestoreCategoryCommand;
use Maatify\Category\Category\Lifecycle\Command\SoftDeleteCategoryCommand;
use Maatify\Category\Category\Ordering\Command\UpdateCategoryDisplayOrderCommand;
use Maatify\Category\Category\Lifecycle\Command\UpdateCategoryStatusCommand;
use Maatify\Category\Category\Lifecycle\Exception\CategoryCodeAlreadyExistsException;
use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Common\Repository\Pdo\PdoCategoryRestoredPosition;
use Maatify\Category\Common\Repository\Pdo\PdoStorageInteger;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use Maatify\PhpPersistence\Transaction\Repository\PdoSavepointTransactionRunner;
use PDO;
use PDOException;

/** PDO write adapter for the Category persistence port. */
final readonly class PdoCategoryCommandRepository implements CategoryCommandRepositoryInterface
{
    private const CATEGORY_TABLE = 'maa_category_categories';

    public function __construct(
        private PDO $pdo,
        private ScopedOrderingManager $orderingManager,
    ) {}

    /** {@inheritDoc} */
    public function create(CreateCategoryCommand $command, DateTimeImmutable $occurredAt): int
    {
        $displayOrder = $this->allocateLastPosition($command->parentId);
        if ($command->parentId !== null || $displayOrder !== 1 || !$this->pdo->inTransaction()) {
            return $this->insert($command, $displayOrder, $occurredAt);
        }

        // The savepoint removes the inserted row from a Host transaction when the position check fails.
        return (new PdoSavepointTransactionRunner($this->pdo))->run(
            function () use ($command, $displayOrder, $occurredAt): int {
                $id = $this->insert($command, $displayOrder, $occurredAt);
                $this->separateFirstRootPosition($id);

                return $id;
            },
        );
    }

    private function insert(CreateCategoryCommand $command, int $displayOrder, DateTimeImmutable $occurredAt): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO `' . self::CATEGORY_TABLE . '` '
            . '(`parent_id`, `code`, `status`, `display_order`, `created_at`, `updated_at`, `deleted_at`) '
            . 'VALUES (:parent_id, :code, :status, :display_order, :created_at, :updated_at, NULL)',
        );
        $timestamp = $this->formatTimestamp($occurredAt);
        try {
            $statement->execute([
                'parent_id' => $command->parentId,
                'code' => $command->code,
                'status' => $command->status->value,
                'display_order' => $displayOrder,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        } catch (PDOException $exception) {
            $driverCode = $exception->errorInfo[1] ?? null;
            if ((is_int($driverCode) || is_string($driverCode)) && (int) $driverCode === 1062) {
                throw CategoryCodeAlreadyExistsException::withCode($command->code, $exception);
            }

            throw $exception;
        }

        $id = PdoStorageInteger::parse($this->pdo->lastInsertId());
        if ($id === null || $id < 1) {
            throw CategoryPersistenceException::invalidAutoIncrementIdentity();
        }

        return $id;
    }

    /** {@inheritDoc} */
    public function move(MoveCategoryCommand $command, DateTimeImmutable $occurredAt): bool
    {
        $currentParentId = $this->activeParentId($command->categoryId);
        if ($currentParentId === false) {
            return false;
        }

        $values = [
            'parent_id' => $command->parentId,
            'updated_at' => $this->formatTimestamp($occurredAt),
            'id' => $command->categoryId,
        ];
        $orderAssignment = '';
        if ($currentParentId !== $command->parentId) {
            // Positions are only comparable among siblings, so a new parent needs a new position.
            $orderAssignment = '`display_order` = :display_order, ';
            $values['display_order'] = $this->allocateLastPosition($command->parentId);
        }

        $statement = $this->pdo->prepare(
            'UPDATE `' . self::CATEGORY_TABLE . '` '
            . 'SET `parent_id` = :parent_id, ' . $orderAssignment . '`updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL',
        );
        $statement->execute($values);

        return $statement->rowCount() > 0 || $this->hasNonDeletedCategory($command->categoryId);
    }

    /** {@inheritDoc} */
    public function softDelete(SoftDeleteCategoryCommand $command, DateTimeImmutable $occurredAt): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE `' . self::CATEGORY_TABLE . '` '
            . 'SET `deleted_at` = :deleted_at, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL',
        );
        $timestamp = $this->formatTimestamp($occurredAt);
        $statement->execute([
            'deleted_at' => $timestamp,
            'updated_at' => $timestamp,
            'id' => $command->categoryId,
        ]);

        return $statement->rowCount() > 0;
    }

    /** {@inheritDoc} */
    public function restore(RestoreCategoryCommand $command, DateTimeImmutable $occurredAt): bool
    {
        $displayOrder = PdoCategoryRestoredPosition::resolve(
            $this->pdo,
            $this->orderingManager,
            $this->orderingConfig(),
            $command->categoryId,
        );
        if ($displayOrder === false) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'UPDATE `' . self::CATEGORY_TABLE . '` '
            . 'SET `deleted_at` = NULL, `display_order` = :display_order, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NOT NULL',
        );
        $statement->execute([
            'display_order' => $displayOrder,
            'updated_at' => $this->formatTimestamp($occurredAt),
            'id' => $command->categoryId,
        ]);

        return $statement->rowCount() > 0;
    }

    /** {@inheritDoc} */
    public function updateStatus(UpdateCategoryStatusCommand $command, DateTimeImmutable $occurredAt): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE `' . self::CATEGORY_TABLE . '` '
            . 'SET `status` = :status, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL',
        );
        $statement->execute([
            'status' => $command->status->value,
            'updated_at' => $this->formatTimestamp($occurredAt),
            'id' => $command->categoryId,
        ]);

        return $statement->rowCount() > 0 || $this->hasNonDeletedCategory($command->categoryId);
    }

    /** {@inheritDoc} */
    public function updateDisplayOrder(
        UpdateCategoryDisplayOrderCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $parentId = $this->activeParentId($command->categoryId);
        if ($parentId === false) {
            return false;
        }

        $moved = $this->orderingManager->moveWithinScope(
            $this->pdo,
            $this->orderingConfig(),
            $parentId,
            $command->categoryId,
            $command->displayOrder,
            $this->formatTimestamp($occurredAt),
        );
        if (!$moved && $this->activeParentId($command->categoryId) !== false) {
            throw CategoryPersistenceException::queryFailed('Category display order');
        }

        return $moved;
    }

    /** Uses a current read to distinguish an unchanged update from an absent non-deleted row. */
    private function hasNonDeletedCategory(int $categoryId): bool
    {
        // MySQL reports changed rows. A locking read distinguishes a no-op
        // from a missing row without relying on the Host transaction snapshot.
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL FOR UPDATE',
        );
        $statement->execute(['id' => $categoryId]);

        return $statement->fetchColumn() !== false;
    }

    /** Returns the stored parent, null for a root Category, or false when the read finds no non-deleted row. */
    private function activeParentId(int $categoryId): int|false|null
    {
        $statement = $this->pdo->prepare(
            'SELECT `parent_id` FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL LIMIT 1' . ($this->pdo->inTransaction() ? ' FOR UPDATE' : ''),
        );
        $statement->execute(['id' => $categoryId]);
        $value = $statement->fetchColumn();

        if ($value === false) {
            return false;
        }
        if ($value === null) {
            return null;
        }

        return PdoStorageInteger::parse($value)
            ?? throw CategoryPersistenceException::invalidStorageValue('parent_id');
    }

    /** Locks the sibling scope and returns the position after its last non-deleted row. */
    private function allocateLastPosition(?int $parentId): int
    {
        $this->lockCreationScope($parentId);
        $orderingConfig = $this->orderingConfig();

        return $this->pdo->inTransaction()
            ? $this->orderingManager->getNextPositionForUpdate($this->pdo, $orderingConfig, $parentId)
            : $this->orderingManager->getNextPosition($this->pdo, $orderingConfig, $parentId);
    }

    /**
     * Serializes creation within the nullable parent scope before asking the
     * shared Ordering API for MAX(display_order) + 1.
     *
     * The Category service owns the surrounding transaction. InnoDB locks the
     * matching scope rows (or the empty indexed scope gap) so concurrent root
     * and child creations cannot calculate the same next position.
     */
    private function lockCreationScope(?int $parentId): void
    {
        $statement = $this->pdo->prepare(
            'SELECT `id` FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `parent_id` <=> :parent_id '
            . 'FOR UPDATE',
        );
        $statement->execute(['parent_id' => $parentId]);
    }

    /**
     * Moves a new root Category after a root that took position 1 at the same time.
     *
     * An empty root scope has no row to lock. Without gap locks, as under READ
     * COMMITTED, concurrent first creations all allocate position 1. Their inserted
     * rows can be locked, so the check waits for the others, or MySQL reports a deadlock.
     */
    private function separateFirstRootPosition(int $id): void
    {
        $holder = $this->pdo->prepare(
            'SELECT 1 FROM `' . self::CATEGORY_TABLE . '` '
            . 'WHERE `parent_id` IS NULL AND `deleted_at` IS NULL AND `display_order` = 1 AND `id` <> :id '
            . 'LIMIT 1 FOR UPDATE',
        );
        $holder->execute(['id' => $id]);
        $isTied = $holder->fetchColumn() !== false;
        $holder->closeCursor();
        if (!$isTied) {
            return;
        }

        $statement = $this->pdo->prepare(
            'UPDATE `' . self::CATEGORY_TABLE . '` SET `display_order` = :display_order WHERE `id` = :id',
        );
        $statement->execute(['display_order' => $this->allocateLastPosition(null), 'id' => $id]);
    }

    private function orderingConfig(): ScopedOrderingConfig
    {
        return new ScopedOrderingConfig(
            table: self::CATEGORY_TABLE,
            scopeColumn: 'parent_id',
            idColumn: 'id',
            orderColumn: 'display_order',
            deletedAtColumn: 'deleted_at',
            nullableScope: true,
            updatedAtColumn: 'updated_at',
        );
    }

    private function formatTimestamp(DateTimeImmutable $occurredAt): string
    {
        return $occurredAt->format('Y-m-d H:i:s');
    }
}
