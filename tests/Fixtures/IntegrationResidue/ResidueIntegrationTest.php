<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Fixtures\IntegrationResidue;

use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use PDO;

/**
 * Leaves residue on purpose. It is outside the test suites and only
 * CategoryIntegrationResidueTest runs it. The tests depend on their order.
 */
final class ResidueIntegrationTest extends CategoryMySqlIntegrationTestCase
{
    private ?PDO $heldConnection = null;

    public function testCleanAtTheStart(): void
    {
        $this->insertCategoryAndCount($this->connection());
        $extra = $this->newConnection();
        $extra->beginTransaction();
        $extra->rollBack();
    }

    public function testLeavesTable(): void
    {
        self::assertNotFalse($this->connection()->exec('CREATE TABLE residue_table (id INT)'));
    }

    public function testLeavesView(): void
    {
        self::assertNotFalse($this->connection()->exec('CREATE VIEW residue_view AS SELECT 1 AS one'));
    }

    public function testLeavesTrigger(): void
    {
        self::assertNotFalse($this->connection()->exec(
            'CREATE TRIGGER residue_trigger BEFORE INSERT ON residue_table FOR EACH ROW SET NEW.id = 1',
        ));
    }

    public function testLeavesProcedure(): void
    {
        self::assertNotFalse($this->connection()->exec('CREATE PROCEDURE residue_procedure() SELECT 1'));
    }

    public function testLeavesEvent(): void
    {
        self::assertNotFalse($this->connection()->exec(
            'CREATE EVENT residue_event ON SCHEDULE EVERY 1 YEAR DISABLE DO SELECT 1',
        ));
    }

    public function testRemovesTableOfAnotherTest(): void
    {
        self::assertNotFalse($this->connection()->exec('DROP TABLE residue_table'));
    }

    public function testLeavesMainTransactionOpen(): void
    {
        $this->connection()->beginTransaction();
        $this->insertCategoryAndCount($this->connection());
    }

    public function testLeavesExtraTransactionOpen(): void
    {
        $this->heldConnection = $this->newConnection();
        $this->heldConnection->beginTransaction();
        $this->insertCategoryAndCount($this->heldConnection);
    }

    public function testFailsWhileHoldingRowLocks(): void
    {
        $this->heldConnection = $this->newConnection();
        $this->heldConnection->beginTransaction();
        $this->insertCategoryAndCount($this->heldConnection);
        self::fail('Deliberate failure.');
    }

    public function testCleanAfterResidue(): void
    {
        $this->insertCategoryAndCount($this->connection());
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
