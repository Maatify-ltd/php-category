<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration\Support;

use Closure;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use WeakReference;

abstract class CategoryMySqlIntegrationTestCase extends TestCase
{
    /** The objects that installSchema() creates, in an order that allows dropping them. */
    private const PACKAGE_OBJECTS = [
        'TRIGGER trg_maa_category_categories_parent_not_self_ai',
        'TRIGGER trg_maa_category_categories_parent_not_self_bu',
        'TABLE maa_category_category_content_fields',
        'TABLE maa_category_category_image_assignments',
        'TABLE maa_category_category_image_roles',
        'TABLE maa_category_category_contents',
        'TABLE maa_category_categories',
    ];

    private ?PDO $connection = null;

    /** @var array<int, WeakReference<PDO>> Sessions opened by the test, by their server connection ID. */
    private array $sessions = [];

    /** Whether the database was empty before the test, so that everything in it belongs to the test. */
    private bool $ownsDatabaseObjects = false;

    protected function setUp(): void
    {
        // Each test has its own session, so no session state reaches the next test.
        $this->connection = $this->newConnection();
        // Nothing is dropped here, because objects found now do not belong to this test.
        $foreignObjects = $this->schemaObjects($this->connection());
        if ($foreignObjects !== []) {
            throw new RuntimeException(
                'The Category test database must be empty before a test. Found: ' . implode(', ', $foreignObjects),
            );
        }
        $this->ownsDatabaseObjects = true;
        $this->installSchema();
    }

    /**
     * Records open transactions and residue before the cleanup hides them, then removes
     * everything in the database. Each step runs even if an earlier one failed, and every residue
     * or failed step fails the test.
     */
    protected function tearDown(): void
    {
        if (!$this->ownsDatabaseObjects) {
            $this->connection = null;

            return;
        }

        $problems = [];
        foreach ($this->attempt($this->openTransactions(...), $problems) ?? [] as $session) {
            $problems[] = 'The test left an open transaction in session ' . $session . '.';
        }

        // A new session cannot be affected by what the test did to its own sessions.
        $cleanup = $this->attempt(self::createConnection(...), $problems);
        if ($cleanup !== null) {
            $this->attempt(static fn() => $cleanup->exec('SET SESSION foreign_key_checks = 0'), $problems);
            foreach (array_keys($this->sessions) as $id) {
                $this->attempt(fn() => $this->endSession($cleanup, $id), $problems);
            }
            // Dropping a table also drops its triggers, so residue is listed before any drop.
            $objects = $this->attempt(fn(): array => $this->schemaObjects($cleanup), $problems) ?? [];
            $residue = array_diff($objects, self::PACKAGE_OBJECTS);
            foreach ($residue as $object) {
                $problems[] = 'The test left ' . $object . '.';
            }
            foreach ([...self::PACKAGE_OBJECTS, ...$residue] as $object) {
                $this->attempt(fn() => $this->dropObject($cleanup, $object), $problems);
            }
            foreach ($this->attempt(fn(): array => $this->schemaObjects($cleanup), $problems) ?? [] as $object) {
                $problems[] = 'The cleanup could not remove ' . $object . '.';
            }
        }
        $this->connection = null;

        if ($problems !== []) {
            // Some PHPUnit versions report only the first failure, so a test that already failed would hide these.
            fwrite(STDERR, sprintf("\n%s:\n%s\n", static::class, implode("\n", $problems)));
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    protected function connection(): PDO
    {
        if ($this->connection === null) {
            throw new RuntimeException('Category MySQL integration connection is not initialized.');
        }

        return $this->connection;
    }

    protected function newConnection(): PDO
    {
        $connection = self::createConnection();
        $statement = $connection->query('SELECT CONNECTION_ID()');
        $id = $statement === false ? null : $statement->fetchColumn();
        if (!is_int($id)) {
            throw new RuntimeException('Unable to identify the MySQL session.');
        }
        $this->sessions[$id] = WeakReference::create($connection);

        return $connection;
    }

    /**
     * Lists every table, view, trigger, routine, and event in the test database.
     *
     * @return list<string>
     */
    protected function schemaObjects(PDO $connection): array
    {
        $statement = $connection->query(
            "SELECT CONCAT(IF(TABLE_TYPE = 'VIEW', 'VIEW ', 'TABLE '), TABLE_NAME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() "
            . "UNION ALL SELECT CONCAT('TRIGGER ', TRIGGER_NAME) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() "
            . "UNION ALL SELECT CONCAT(ROUTINE_TYPE, ' ', ROUTINE_NAME) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() "
            . "UNION ALL SELECT CONCAT('EVENT ', EVENT_NAME) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()",
        );
        if ($statement === false) {
            throw new RuntimeException('Unable to list the objects in the test database.');
        }

        $objects = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $object) {
            if (!is_string($object)) {
                throw new RuntimeException('The test database object list is incomplete.');
            }
            $objects[] = $object;
        }
        sort($objects);

        return $objects;
    }

    /** @return list<int> */
    protected function openTransactions(): array
    {
        $open = [];
        foreach ($this->sessions as $id => $session) {
            // PHP closes a released connection, which ends its transaction.
            if ($session->get()?->inTransaction() === true) {
                $open[] = $id;
            }
        }

        return $open;
    }

    /** Ends a session on the server so that its locks cannot block the cleanup. */
    protected function endSession(PDO $cleanup, int $id): void
    {
        try {
            $cleanup->exec('KILL ' . $id);
        } catch (PDOException $exception) {
            // 1094 means that the session has already ended.
            if (($exception->errorInfo[1] ?? null) !== 1094) {
                throw $exception;
            }
        }
    }

    /**
     * @template T
     * @param Closure(): T $step
     * @param list<string> $problems
     * @return T|null
     */
    private function attempt(Closure $step, array &$problems): mixed
    {
        try {
            return $step();
        } catch (Throwable $exception) {
            $problems[] = 'A cleanup step failed: ' . $exception->getMessage();

            return null;
        }
    }

    private static function createConnection(): PDO
    {
        $dsn = self::requiredEnvironmentVariable('CATEGORY_TEST_DSN');
        $username = self::requiredEnvironmentVariable('CATEGORY_TEST_DB_USER');
        $password = self::requiredEnvironmentVariable('CATEGORY_TEST_DB_PASSWORD');

        try {
            $connection = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            // By default a schema change waits up to a year for a session that still uses the table.
            $connection->exec('SET SESSION lock_wait_timeout = 10');

            return $connection;
        } catch (PDOException $exception) {
            throw new RuntimeException('Category MySQL integration connection failed.', 0, $exception);
        }
    }

    private static function requiredEnvironmentVariable(string $name): string
    {
        $value = getenv($name);
        if (!is_string($value) || trim($value) === '') {
            throw new RuntimeException(sprintf(
                '%s must be configured for Category integration tests; run composer test:integration or copy env.testing.example to env.testing.',
                $name,
            ));
        }

        return $value;
    }

    protected function installSchema(): void
    {
        $schemaPath = dirname(__DIR__, 3) . '/schema/category.sql';
        $schema = file_get_contents($schemaPath);
        if ($schema === false) {
            throw new RuntimeException('Unable to read the canonical Category schema.');
        }

        $patterns = [
            '/^[ \t]*--[^\r\n]*(?:\r\n|\n|$)/m',
            '/^[ \t]*DELIMITER[ \t]+\S+[ \t]*$/mi',
        ];
        $schema = preg_replace($patterns, '', $schema);
        if ($schema === null) {
            throw new RuntimeException('Unable to normalize the canonical Category schema.');
        }

        $statements = preg_split(
            '/;\s*(?=CREATE\s+(?:TABLE|TRIGGER)\b)/i',
            str_replace('$$', ';', trim($schema)),
            -1,
            PREG_SPLIT_NO_EMPTY,
        );
        if (!is_array($statements) || count($statements) !== 7) {
            throw new RuntimeException('The canonical Category schema must contain five tables and two triggers.');
        }

        foreach ($statements as $statement) {
            $this->connection()->exec($statement);
        }
    }

    protected function dropSchema(): void
    {
        foreach (self::PACKAGE_OBJECTS as $object) {
            $this->dropObject($this->connection(), $object);
        }
    }

    private function dropObject(PDO $connection, string $object): void
    {
        [$type, $name] = explode(' ', $object, 2);
        $connection->exec("DROP {$type} IF EXISTS `" . str_replace('`', '``', $name) . '`');
    }
}
