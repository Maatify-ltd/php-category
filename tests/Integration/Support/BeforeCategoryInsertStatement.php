<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration\Support;

use Closure;
use PDO;
use PDOStatement;

/** Runs a callback once, after a creation allocates its position and before its Category insert executes. */
final class BeforeCategoryInsertStatement extends PDOStatement
{
    /** @param Closure(): void $callback */
    private function __construct(private readonly Closure $callback) {}

    /** @param Closure(): void $callback */
    public static function register(PDO $connection, Closure $callback): void
    {
        $connection->setAttribute(PDO::ATTR_STATEMENT_CLASS, [
            self::class,
            [static function () use ($connection, $callback): void {
                $connection->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
                $callback();
            }],
        ]);
    }

    /** @param array<array-key, mixed>|null $params */
    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, 'INSERT INTO `maa_category_categories`')) {
            ($this->callback)();
        }

        return parent::execute($params);
    }
}
