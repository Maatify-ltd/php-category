<?php

declare(strict_types=1);

namespace Maatify\Category\Common\Infrastructure;

use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use PDO;

/** Chooses the display order that keeps a restored row's ordering scope free of ties. */
final class PdoCategoryRestoredPosition
{
    private function __construct() {}

    /**
     * Returns the stored position while no non-deleted row holds it, the next
     * position after the scope's last row otherwise, or false when the
     * identity has no soft-deleted row.
     *
     * The caller owns the transaction that keeps the scope lock until its write.
     * Each result is closed before the next statement because the Host may
     * disable buffered queries.
     */
    public static function resolve(
        PDO $pdo,
        ScopedOrderingManager $orderingManager,
        ScopedOrderingConfig $config,
        int $id,
    ): int|false {
        $table = $config->quotedTable();
        $scopeColumn = $config->quotedScopeColumn();
        $orderColumn = $config->quotedOrderColumn();
        $deletedAtColumn = $config->quotedDeletedAtColumn();

        $target = $pdo->prepare(
            "SELECT {$scopeColumn}, {$orderColumn} FROM {$table} "
            . "WHERE {$config->quotedIdColumn()} = :id AND {$deletedAtColumn} IS NOT NULL FOR UPDATE",
        );
        $target->execute(['id' => $id]);
        $row = $target->fetch(PDO::FETCH_NUM);
        $target->closeCursor();
        if (!is_array($row)) {
            return false;
        }

        $scope = $row[0] ?? null;
        if ($scope !== null && !is_int($scope) && !is_string($scope)) {
            throw CategoryPersistenceException::unexpectedColumnType($config->scopeColumn ?? 'scope');
        }
        $storedOrder = $row[1] ?? null;
        if (!is_int($storedOrder) && !(is_string($storedOrder) && ctype_digit($storedOrder))) {
            throw CategoryPersistenceException::unexpectedColumnType($config->orderColumn);
        }

        $scopeLock = $pdo->prepare(
            "SELECT {$config->quotedIdColumn()} FROM {$table} WHERE {$scopeColumn} <=> :scope FOR UPDATE",
        );
        $scopeLock->execute(['scope' => $scope]);
        $scopeLock->closeCursor();

        // A locking read sees positions committed after the Host snapshot.
        $holder = $pdo->prepare(
            "SELECT 1 FROM {$table} WHERE {$scopeColumn} <=> :scope "
            . "AND {$deletedAtColumn} IS NULL AND {$orderColumn} = :position LIMIT 1 FOR UPDATE",
        );
        $holder->execute(['scope' => $scope, 'position' => (int) $storedOrder]);
        $isFree = $holder->fetchColumn() === false;
        $holder->closeCursor();
        if ($isFree) {
            return (int) $storedOrder;
        }

        return $pdo->inTransaction()
            ? $orderingManager->getNextPositionForUpdate($pdo, $config, $scope)
            : $orderingManager->getNextPosition($pdo, $config, $scope);
    }
}
