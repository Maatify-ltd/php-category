<?php

declare(strict_types=1);

namespace Maatify\Category\Common\Infrastructure;

use Closure;
use Maatify\Category\Common\Exception\CategoryPersistenceException;
use PDO;

/** Discovers which Category row a restore tries to lock before its target. */
final readonly class PdoCategoryOwnerLookup
{
    /** @param (Closure(): PDO)|null $scopeLookup */
    public function __construct(
        private PDO $pdo,
        private string $table,
        private string $ownerColumn,
        private ?Closure $scopeLookup = null,
    ) {}

    /**
     * Returns the owning Category identity, or null for a root or missing row.
     *
     * An open Host transaction may hold an older snapshot, and a current read
     * on its connection would lock the target. The separate autocommit lookup
     * avoids both. Rows it cannot see are read on the Host connection.
     *
     * The result is not locked and can be outdated: the relation can change
     * afterwards, and the lookup cannot see an uncommitted Host change.
     * Callers must validate with current reads.
     */
    public function find(int $id): ?int
    {
        if ($this->scopeLookup !== null && $this->pdo->inTransaction()) {
            $owner = $this->read(($this->scopeLookup)(), $id);
            if ($owner !== false) {
                return $owner;
            }
        }

        $owner = $this->read($this->pdo, $id);

        return $owner === false ? null : $owner;
    }

    /** Returns false when the connection sees no row. */
    private function read(PDO $pdo, int $id): int|false|null
    {
        $statement = $pdo->prepare("SELECT `{$this->ownerColumn}` FROM `{$this->table}` WHERE `id` = :id");
        $statement->execute(['id' => $id]);
        $value = $statement->fetchColumn();
        $statement->closeCursor();

        if ($value === null || $value === false) {
            return $value;
        }
        if (!is_int($value) && !ctype_digit($value)) {
            throw CategoryPersistenceException::unexpectedColumnType($this->ownerColumn);
        }

        return (int) $value;
    }
}
