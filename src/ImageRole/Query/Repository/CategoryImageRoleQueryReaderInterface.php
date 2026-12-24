<?php

declare(strict_types=1);

namespace Maatify\Category\ImageRole\Query\Repository;

use Maatify\Category\ImageRole\Query\DTO\CategoryImageRoleDTO;

/** Read port consumed by Image Role mutation orchestration. */
interface CategoryImageRoleQueryReaderInterface
{
    /** Reads current data and locks the row within the caller’s transaction, including deleted rows. */
    public function findImageRoleByIdForUpdate(int $roleId): ?CategoryImageRoleDTO;
}
