<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Integration;

use DOMDocument;
use DOMElement;
use Maatify\Category\Tests\Integration\Support\CategoryMySqlIntegrationTestCase;

final class CategoryIntegrationResidueTest extends CategoryMySqlIntegrationTestCase
{
    /** Runs tests that leave residue on purpose and checks that each one is rejected. */
    public function testResidueFailsTheTestThatLeavesItAndCleanupStillRuns(): void
    {
        $objectsBefore = array_values(array_diff($this->schemaObjects(), $this->packageObjects()));
        try {
            $results = $this->runResidueTests();
            $objectsAfter = $this->schemaObjects();
        } finally {
            foreach (['EVENT', 'PROCEDURE', 'VIEW', 'TABLE'] as $type) {
                $this->connection()->exec("DROP {$type} IF EXISTS residue_" . strtolower($type));
            }
        }

        $changed = 'The test changed the objects in the database.';
        $open = 'The test left an open transaction.';
        $expected = [
            'testCleanAtTheStart' => null,
            'testLeavesTable' => $changed,
            'testLeavesView' => $changed,
            'testLeavesTrigger' => $changed,
            'testLeavesProcedure' => $changed,
            'testLeavesEvent' => $changed,
            'testRemovesTableOfAnotherTest' => $changed,
            'testLeavesMainTransactionOpen' => $open,
            'testLeavesExtraTransactionOpen' => $open,
            'testFailsWhileHoldingRowLocks' => 'Deliberate failure.',
            'testCleanAfterResidue' => null,
        ];
        self::assertSame(array_keys($expected), array_keys($results));
        foreach ($expected as $test => $message) {
            if ($message === null) {
                self::assertSame('', $results[$test], $test);
            } else {
                self::assertStringContainsString($message, $results[$test], $test);
            }
        }

        // The package schema is gone even after failed tests; only the deliberate residue remains.
        $expectedObjects = [...$objectsBefore, 'EVENT residue_event', 'PROCEDURE residue_procedure', 'VIEW residue_view'];
        sort($expectedObjects);
        self::assertSame($expectedObjects, $objectsAfter);
    }

    /** @return list<string> */
    private function packageObjects(): array
    {
        $installed = $this->schemaObjects();
        $this->dropSchema();
        $objects = array_values(array_diff($installed, $this->schemaObjects()));
        self::assertCount(7, $objects);

        return $objects;
    }

    /** @return array<string, string> Failure text by test name, empty for a passed test. */
    private function runResidueTests(): array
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
                    $root . '/tests/Fixtures/IntegrationResidue/ResidueIntegrationTest.php',
                ],
                [1 => ['pipe', 'w']],
                $pipes,
                $root,
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            self::assertIsString($output);
            self::assertSame(1, proc_close($process), $output);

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

        return $results;
    }
}
