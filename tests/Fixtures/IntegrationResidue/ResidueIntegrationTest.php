<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Fixtures\IntegrationResidue;

use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use PDO;
use RuntimeException;

/**
 * Leaves residue on purpose. It is outside the test suites and only
 * CategoryIntegrationResidueTest runs it. Each test creates all the state it needs.
 */
final class ResidueIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    /** @var list<PDO> Keeps sessions open after the test method returns. */
    public array $heldConnections = [];
    private bool $failInspection = false;
    private ?int $sessionThatCannotEnd = null;

    public function testCleanFirst(): void
    {
        $this->insertCategoryAndCount($this->connection());
        $extra = $this->newConnection();
        $extra->beginTransaction();
        $extra->rollBack();
    }

    public function testLeavesTable(): void
    {
        $this->create('TABLE residue_table (id INT)');
    }

    public function testLeavesTableThatReferencesThePackage(): void
    {
        $this->create(
            'TABLE residue_child (category_id BIGINT UNSIGNED, '
            . 'FOREIGN KEY (category_id) REFERENCES maa_category_categories (id))',
        );
    }

    public function testLeavesView(): void
    {
        $this->create('VIEW residue_view AS SELECT 1 AS one');
    }

    public function testLeavesTriggerOnItsOwnTable(): void
    {
        $this->create('TABLE residue_table (id INT)');
        $this->create('TRIGGER residue_trigger BEFORE INSERT ON residue_table FOR EACH ROW SET NEW.id = 1');
    }

    public function testLeavesTriggerOnAPackageTable(): void
    {
        $this->create('TRIGGER residue_trigger BEFORE INSERT ON maa_category_categories FOR EACH ROW SET NEW.code = NEW.code');
    }

    public function testLeavesRoutines(): void
    {
        $this->create('PROCEDURE residue_procedure() SELECT 1');
        $this->create('FUNCTION residue_function() RETURNS INT DETERMINISTIC RETURN 1');
    }

    public function testLeavesEvent(): void
    {
        $this->create('EVENT residue_event ON SCHEDULE EVERY 1 YEAR DISABLE DO SELECT 1');
    }

    public function testLeavesMainTransactionOpen(): void
    {
        $this->connection()->beginTransaction();
        $this->insertCategoryAndCount($this->connection());
    }

    public function testLeavesExtraTransactionOpen(): void
    {
        $this->holdRowLock();
    }

    public function testFailsWhileHoldingRowLocks(): void
    {
        $this->holdRowLock();
        self::fail('Deliberate test failure.');
    }

    public function testInspectionFails(): void
    {
        $this->create('TABLE residue_table (id INT)');
        $this->holdRowLock();
        $this->failInspection = true;
    }

    public function testEndingOneSessionFails(): void
    {
        $this->create('TABLE residue_table (id INT)');
        $first = $this->newConnection();
        $statement = $first->query('SELECT CONNECTION_ID()');
        self::assertNotFalse($statement);
        $id = $statement->fetchColumn();
        self::assertIsInt($id);
        $this->sessionThatCannotEnd = $id;
        $this->holdRowLock();
    }

    public function testCleanLast(): void
    {
        $this->insertCategoryAndCount($this->connection());
    }

    protected function openTransactions(): array
    {
        if ($this->failInspection) {
            throw new RuntimeException('Deliberate inspection failure.');
        }

        return parent::openTransactions();
    }

    protected function endSession(PDO $cleanup, int $id): void
    {
        if ($id === $this->sessionThatCannotEnd) {
            throw new RuntimeException('Deliberate session failure.');
        }
        parent::endSession($cleanup, $id);
    }

    private function create(string $definition): void
    {
        self::assertNotFalse($this->connection()->exec('CREATE ' . $definition));
    }

    private function holdRowLock(): void
    {
        $connection = $this->newConnection();
        $connection->beginTransaction();
        $this->insertCategoryAndCount($connection);
        $this->heldConnections[] = $connection;
    }

    private function insertCategoryAndCount(PDO $connection): void
    {
        $connection->exec(
            'INSERT INTO maa_category_categories (code, status, display_order, created_at, updated_at) '
            . "VALUES ('residue', 'active', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00')",
        );
        $statement = $connection->query('SELECT COUNT(*) FROM maa_category_categories');
        self::assertNotFalse($statement);
        self::assertSame(1, $statement->fetchColumn());
    }
}
