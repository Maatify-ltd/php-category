<?php

declare(strict_types=1);

namespace Maatify\Category\ImageRole\Repository\Pdo;

use DateTimeImmutable;
use Maatify\Category\ImageRole\Lifecycle\Command\CreateCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\RestoreCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\SoftDeleteCategoryImageRoleCommand;
use Maatify\Category\ImageRole\Lifecycle\Command\UpdateCategoryImageRoleStatusCommand;
use Maatify\Category\ImageRole\Repository\CategoryImageRoleCommandRepositoryInterface;
use Maatify\Category\ImageRole\Lifecycle\Exception\CategoryImageRoleAlreadyExistsException;
use Maatify\Category\Common\Exception\CategoryPersistenceException;
use Maatify\Category\Common\Repository\Pdo\PdoStorageInteger;
use PDO;
use PDOException;

/** PDO write adapter for the package-owned Category Image Role registry. */
final readonly class PdoCategoryImageRoleCommandRepository implements CategoryImageRoleCommandRepositoryInterface
{
    private const ROLE_TABLE = 'maa_category_category_image_roles';

    public function __construct(private PDO $pdo) {}

    /** {@inheritDoc} */
    public function create(CreateCategoryImageRoleCommand $command, DateTimeImmutable $occurredAt): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO `' . self::ROLE_TABLE . '` '
            . '(`role_key`, `status`, `created_at`, `updated_at`, `deleted_at`) '
            . 'VALUES (:role_key, :status, :created_at, :updated_at, NULL)',
        );
        $timestamp = $this->formatTimestamp($occurredAt);
        try {
            $statement->execute([
                'role_key' => $command->roleKey,
                'status' => $command->status->value,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        } catch (PDOException $exception) {
            $driverCode = $exception->errorInfo[1] ?? null;
            if ((is_int($driverCode) || is_string($driverCode)) && (int) $driverCode === 1062) {
                throw CategoryImageRoleAlreadyExistsException::withKey($command->roleKey, $exception);
            }

            throw $exception;
        }

        $id = PdoStorageInteger::parse($this->pdo->lastInsertId());
        if ($id === null || $id < 1) {
            throw CategoryPersistenceException::invalidImageRoleAutoIncrementIdentity();
        }

        return $id;
    }

    /** {@inheritDoc} */
    public function updateStatus(
        UpdateCategoryImageRoleStatusCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE `' . self::ROLE_TABLE . '` '
            . 'SET `status` = :status, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL',
        );
        $statement->execute([
            'status' => $command->status->value,
            'updated_at' => $this->formatTimestamp($occurredAt),
            'id' => $command->roleId,
        ]);

        if ($statement->rowCount() > 0) {
            return true;
        }

        // Use a current read because a no-op UPDATE can match a row newer
        // than the Host transaction's consistent-read snapshot.
        $exists = $this->pdo->prepare(
            'SELECT 1 FROM `' . self::ROLE_TABLE . '` '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL FOR UPDATE',
        );
        $exists->execute(['id' => $command->roleId]);

        return $exists->fetchColumn() !== false;
    }

    /** {@inheritDoc} */
    public function softDelete(
        SoftDeleteCategoryImageRoleCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE `' . self::ROLE_TABLE . '` '
            . 'SET `deleted_at` = :deleted_at, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NULL',
        );
        $timestamp = $this->formatTimestamp($occurredAt);
        $statement->execute([
            'deleted_at' => $timestamp,
            'updated_at' => $timestamp,
            'id' => $command->roleId,
        ]);

        return $statement->rowCount() > 0;
    }

    /** {@inheritDoc} */
    public function restore(
        RestoreCategoryImageRoleCommand $command,
        DateTimeImmutable $occurredAt,
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE `' . self::ROLE_TABLE . '` '
            . 'SET `deleted_at` = NULL, `updated_at` = :updated_at '
            . 'WHERE `id` = :id AND `deleted_at` IS NOT NULL',
        );
        $statement->execute([
            'updated_at' => $this->formatTimestamp($occurredAt),
            'id' => $command->roleId,
        ]);

        return $statement->rowCount() > 0;
    }

    private function formatTimestamp(DateTimeImmutable $occurredAt): string
    {
        return $occurredAt->format('Y-m-d H:i:s');
    }
}
