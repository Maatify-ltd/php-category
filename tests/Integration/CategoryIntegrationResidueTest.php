<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use DOMDocument;
use DOMElement;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;

final class CategoryIntegrationResidueTest extends CategoryMySqlIntegrationTestCase
{
    private const OPEN = 'The test left an open transaction in session ';
    private const RESIDUE = [
        'testCleanFirst' => [],
        'testLeavesTable' => ['The test left TABLE residue_table.'],
        'testLeavesTableThatReferencesThePackage' => ['The test left TABLE residue_child.'],
        'testLeavesView' => ['The test left VIEW residue_view.'],
        'testLeavesTriggerOnItsOwnTable' => ['The test left TABLE residue_table.', 'The test left TRIGGER residue_trigger.'],
        'testLeavesTriggerOnAPackageTable' => ['The test left TRIGGER residue_trigger.'],
        'testLeavesRoutines' => ['The test left FUNCTION residue_function.', 'The test left PROCEDURE residue_procedure.'],
        'testLeavesEvent' => ['The test left EVENT residue_event.'],
        'testLeavesMainTransactionOpen' => [self::OPEN],
        'testLeavesExtraTransactionOpen' => [self::OPEN],
        'testFailsWhileHoldingRowLocks' => ['Deliberate test failure.'],
        'testInspectionFails' => ['Deliberate inspection failure.', 'The test left TABLE residue_table.'],
        'testEndingOneSessionFails' => [self::OPEN, 'Deliberate session failure.', 'The test left TABLE residue_table.'],
        'testCleanLast' => [],
    ];

    /**
     * A test refuses to start on a database that is not empty, so the clean result
     * of each neighbor in both orders also proves the cleanup of the test before it.
     */
    #[TestWith(['default'])]
    #[TestWith(['reverse'])]
    public function testResidueFailsItsTestAndNeverReachesTheNextOne(string $order): void
    {
        $this->dropSchema();
        [$results, $errors] = $this->runResidueTests(1, '--order-by', $order);

        $expectedOrder = array_keys(self::RESIDUE);
        self::assertSame($order === 'default' ? $expectedOrder : array_reverse($expectedOrder), array_keys($results));
        foreach (self::RESIDUE as $test => $messages) {
            if ($messages === []) {
                self::assertSame('', $results[$test], $test);
            }
            foreach ($messages as $message) {
                self::assertStringContainsString($message, $results[$test], $test);
            }
            self::assertStringNotContainsString('must be empty before a test', $results[$test], $test);
            self::assertStringNotContainsString('The cleanup could not remove', $results[$test], $test);
        }
        // Four tests leave a transaction open. Some PHPUnit versions do not report it for
        // testFailsWhileHoldingRowLocks, which has already failed, but the error output has it.
        self::assertSame(4, substr_count($errors, "\n" . self::OPEN));
        self::assertSame([], $this->schemaObjects($this->connection()));
    }

    #[TestWith(['residue_seed'])]
    #[TestWith(['maa_category_categories'])]
    public function testDatabaseThatIsNotEmptyIsRefusedAndLeftUntouched(string $table): void
    {
        $this->dropSchema();
        $this->connection()->exec("CREATE TABLE {$table} (id INT)");
        $this->connection()->exec("INSERT INTO {$table} VALUES (7)");
        try {
            [$results] = $this->runResidueTests(2, '--filter', 'testClean');
            self::assertSame(['testCleanFirst', 'testCleanLast'], array_keys($results));
            foreach ($results as $failure) {
                self::assertStringContainsString('must be empty before a test. Found: TABLE ' . $table, $failure);
            }
            self::assertSame(['TABLE ' . $table], $this->schemaObjects($this->connection()));
            $rows = $this->connection()->query("SELECT id FROM {$table}");
            self::assertNotFalse($rows);
            self::assertSame([7], $rows->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            $this->connection()->exec("DROP TABLE IF EXISTS {$table}");
        }
    }

    /**
     * @return array{array<string, string>, string} Failure text by test name, empty for a passed test, and the error output.
     */
    private function runResidueTests(int $expectedExitCode, string $option, string $value): array
    {
        $root = dirname(__DIR__, 2);
        $log = tempnam(sys_get_temp_dir(), 'category-residue-');
        self::assertIsString($log);
        try {
            $process = proc_open(
                [
                    PHP_BINARY,
                    $root . '/vendor/phpunit/phpunit/phpunit',
                    '--no-configuration',
                    '--do-not-cache-result',
                    '--bootstrap',
                    $root . '/tests/bootstrap.php',
                    '--log-junit',
                    $log,
                    $option,
                    $value,
                    $root . '/tests/Fixtures/IntegrationResidue/ResidueIntegrationTest.php',
                ],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $root,
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertIsString($output);
            self::assertIsString($errors);
            self::assertSame($expectedExitCode, proc_close($process), $output);

            $document = new DOMDocument();
            self::assertTrue($document->load($log), $output);
        } finally {
            unlink($log);
        }

        $results = [];
        foreach ($document->getElementsByTagName('testcase') as $test) {
            $failure = '';
            foreach ($test->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $failure .= $child->textContent;
                }
            }
            $results[$test->getAttribute('name')] = $failure;
        }

        return [$results, $errors];
    }
}
