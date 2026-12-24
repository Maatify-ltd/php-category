<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration\Support;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WeakReference;

abstract class CategoryMySqlIntegrationTestCase extends TestCase
{
    private const CATEGORY_TABLE = 'maa_category_categories';
    private const CONTENT_TABLE = 'maa_category_category_contents';
    private const IMAGE_ASSIGNMENT_TABLE = 'maa_category_category_image_assignments';
    private const IMAGE_ROLE_TABLE = 'maa_category_category_image_roles';
    private const CONTENT_FIELD_TABLE = 'maa_category_category_content_fields';
    private const INSERT_TRIGGER = 'trg_maa_category_categories_parent_not_self_ai';
    private const UPDATE_TRIGGER = 'trg_maa_category_categories_parent_not_self_bu';

    private ?PDO $connection = null;

    /** @var array<int, WeakReference<PDO>> Extra sessions by their server connection ID. */
    private array $extraSessions = [];

    /** @var list<string> */
    private array $objectsBeforeTest = [];

    protected function setUp(): void
    {
        // Each test has its own session, so no session state reaches the next test.
        $this->connection = self::createConnection();
        $this->dropSchema();
        $this->objectsBeforeTest = $this->schemaObjects();
        $this->installSchema();
    }

    /**
     * Looks for open transactions before the cleanup ends them, always cleans up,
     * and only then compares the whole database with its state before the test.
     */
    protected function tearDown(): void
    {
        $openTransactions = $this->openTransactions();
        try {
            $this->endExtraSessions();
            $this->dropSchema();
            $objectsAfterTest = $this->schemaObjects();
        } finally {
            $this->connection = null;
        }

        self::assertSame([], $openTransactions, 'The test left an open transaction.');
        self::assertSame($this->objectsBeforeTest, $objectsAfterTest, 'The test changed the objects in the database.');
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
            throw new RuntimeException('Unable to identify the extra MySQL session.');
        }
        $this->extraSessions[$id] = WeakReference::create($connection);

        return $connection;
    }

    /**
     * Lists every table, view, trigger, routine, and event in the test database.
     *
     * @return list<string>
     */
    protected function schemaObjects(): array
    {
        $statement = $this->connection()->query(
            "SELECT CONCAT(TABLE_TYPE, ' ', TABLE_NAME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() "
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

    /** @return list<string> */
    private function openTransactions(): array
    {
        $open = $this->connection()->inTransaction() ? ['main session'] : [];
        foreach ($this->extraSessions as $id => $session) {
            // PHP closes a released connection, which ends its transaction.
            if ($session->get()?->inTransaction() === true) {
                $open[] = 'extra session ' . $id;
            }
        }

        return $open;
    }

    /** Ends extra sessions on the server so that a failed test cannot block the schema drop. */
    private function endExtraSessions(): void
    {
        foreach (array_keys($this->extraSessions) as $id) {
            try {
                $this->connection()->exec('KILL ' . $id);
            } catch (PDOException $exception) {
                // 1094 means that the session has already ended.
                if (($exception->errorInfo[1] ?? null) !== 1094) {
                    throw $exception;
                }
            }
        }
        $this->extraSessions = [];
    }

    private static function createConnection(): PDO
    {
        $dsn = self::requiredEnvironmentVariable('CATEGORY_TEST_DSN');
        $username = self::requiredEnvironmentVariable('CATEGORY_TEST_DB_USER');
        $password = self::requiredEnvironmentVariable('CATEGORY_TEST_DB_PASSWORD');

        try {
            return new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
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
        $connection = $this->connection();
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        $connection->exec('DROP TRIGGER IF EXISTS `' . self::INSERT_TRIGGER . '`');
        $connection->exec('DROP TRIGGER IF EXISTS `' . self::UPDATE_TRIGGER . '`');
        $connection->exec('DROP TABLE IF EXISTS `' . self::CONTENT_FIELD_TABLE . '`');
        $connection->exec('DROP TABLE IF EXISTS `' . self::IMAGE_ASSIGNMENT_TABLE . '`');
        $connection->exec('DROP TABLE IF EXISTS `' . self::IMAGE_ROLE_TABLE . '`');
        $connection->exec('DROP TABLE IF EXISTS `' . self::CONTENT_TABLE . '`');
        $connection->exec('DROP TABLE IF EXISTS `' . self::CATEGORY_TABLE . '`');
    }
}
