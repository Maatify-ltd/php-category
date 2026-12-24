<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Tooling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the documented historical RC.2 command against a disposable repository.
 */
final class HistoricalReleaseGuardTest extends TestCase
{
    private const string GUIDE = '/docs/guides/PACKAGE_ARCHIVE_VERIFICATION.md';
    private const string QUALIFIED_SHA = '077e5693aec227a1b2551f18f0cef0b2a4db4987';

    /** Commits a changed verifier, then prints the qualified commit that must stay the reference. */
    private const string SETUP = <<<'BASH'
        set -euo pipefail
        mkdir -p repository/scripts/ci
        cd repository
        git init -q
        printf 'echo QUALIFIED_VERIFIER\n' > scripts/ci/check-package-archives.sh
        printf 'ignored.txt\n' > .gitignore
        git add .gitignore scripts/ci/check-package-archives.sh
        git commit -q -m qualified
        git tag v1.0.0-rc.2
        printf 'echo CHANGED_VERIFIER\n' > scripts/ci/check-package-archives.sh
        git commit -q -a -m later
        git branch later
        git reset -q --hard v1.0.0-rc.2
        git rev-parse HEAD
        BASH;

    private string $workspace;

    protected function setUp(): void
    {
        $workspace = tempnam(sys_get_temp_dir(), 'category-guard-');
        self::assertNotFalse($workspace);
        self::assertTrue(unlink($workspace));
        self::assertTrue(mkdir($workspace));
        $this->workspace = $workspace;
    }

    protected function tearDown(): void
    {
        exec('rm -rf -- ' . escapeshellarg($this->workspace));
    }

    #[DataProvider('acceptedStateProvider')]
    public function testRunsTheQualifiedVerifierFromAnExactCheckout(string $change): void
    {
        [$status, $output] = $this->runGuardAfter($change);

        self::assertSame(0, $status, $output);
        self::assertSame('QUALIFIED_VERIFIER', $output);
    }

    /** @return iterable<string, array{string}> */
    public static function acceptedStateProvider(): iterable
    {
        yield 'exact checkout' => [':'];
        yield 'inherited Git environment' => ['export GIT_DIR=/nonexistent GIT_INDEX_FILE=/nonexistent'];
    }

    #[DataProvider('rejectedStateProvider')]
    public function testStopsBeforeTheVerifierWhenTheCheckoutIsNotQualified(string $change): void
    {
        [$status, $output] = $this->runGuardAfter($change);

        self::assertNotSame(0, $status, $output);
        self::assertStringNotContainsString('_VERIFIER', $output);
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedStateProvider(): iterable
    {
        $edit = "printf 'echo CHANGED_VERIFIER\\n' > scripts/ci/check-package-archives.sh";
        yield 'missing tag' => ['git tag -d v1.0.0-rc.2'];
        yield 'tag on another commit' => ['git tag -f v1.0.0-rc.2 later'];
        yield 'another checked-out commit' => ['git checkout -q later'];
        yield 'subdirectory' => ['cd scripts'];
        yield 'changed file' => [$edit];
        yield 'staged file' => [$edit . ' && git add scripts/ci/check-package-archives.sh'];
        yield 'missing file' => ['rm .gitignore'];
        yield 'untracked file hidden by configuration' => ['git config status.showUntrackedFiles no && touch extra.txt'];
        yield 'ignored file' => ['touch ignored.txt'];
        yield 'unreadable index' => ["printf 'bad' > .git/index"];
        yield 'change hidden by assume-unchanged' => [
            'git update-index --assume-unchanged scripts/ci/check-package-archives.sh && ' . $edit,
        ];
        yield 'change hidden by skip-worktree' => [
            'git update-index --skip-worktree scripts/ci/check-package-archives.sh && ' . $edit,
        ];
        yield 'commit replaced by a replacement ref' => ['git replace HEAD later && git reset -q --hard HEAD'];
        yield 'executable state hidden by configuration' => [
            'git config core.fileMode false && chmod +x scripts/ci/check-package-archives.sh',
        ];
    }

    /** @return array{int, string} */
    private function runGuardAfter(string $change): array
    {
        [$status, $sha] = $this->bash(self::SETUP);
        self::assertSame(0, $status, $sha);

        $guard = str_replace(self::QUALIFIED_SHA, $sha, self::documentedCommand());

        [$status, $output] = $this->bash(
            "cd repository && { " . $change . "; } > /dev/null && echo FIXTURE_READY || exit 99\n" . $guard,
        );
        // Without this marker, a fixture that failed to build would look like a rejected checkout.
        self::assertStringStartsWith('FIXTURE_READY', $output, 'The fixture failed before the guard ran: ' . $change);

        return [$status, trim(substr($output, strlen('FIXTURE_READY')))];
    }

    private static function documentedCommand(): string
    {
        $guide = file_get_contents(dirname(__DIR__, 3) . self::GUIDE);
        self::assertNotFalse($guide);
        $pattern = '/^## Historical RC\.2 verification$.*?^```bash\n(.*?)^```$/ms';
        if (preg_match($pattern, $guide, $match) !== 1) {
            self::fail('The guide does not document the historical RC.2 command.');
        }
        self::assertSame(1, substr_count($match[1], self::QUALIFIED_SHA));

        return $match[1];
    }

    /** @return array{int, string} */
    private function bash(string $script): array
    {
        $file = $this->workspace . '/script.sh';
        self::assertNotFalse(file_put_contents($file, $script));
        $command = 'cd ' . escapeshellarg($this->workspace)
            . ' && env -i PATH="$PATH" HOME="$PWD" GIT_CONFIG_NOSYSTEM=1'
            . ' GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.invalid'
            . ' GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.invalid bash script.sh 2>&1';
        exec($command, $lines, $status);

        return [$status, implode("\n", $lines)];
    }
}
