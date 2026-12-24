<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Tooling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReleasePresentationVerifierTest extends TestCase
{
    private const string TARGET = '9.8.7-rc.6';
    private const string INSTALL = 'composer require maatify/php-category:9.8.7-rc.6';
    private const string STABLE_TARGET = '9.8.7';
    private const array STABLE_CHANGES = [
        'CHANGELOG.md' => ['## [9.8.7-rc.6]' => '## [9.8.7]'],
        'README.md' => ['v9.8.7--rc.6' => 'v9.8.7', self::INSTALL => 'composer require maatify/php-category:9.8.7'],
        'SECURITY.md' => ['| `v9.8.7-rc.6` | Prepared Release Candidate |' => '| `v9.8.7` | Prepared Stable Release |'],
    ];
    private const array FILES = ['CHANGELOG.md', 'README.md', 'SECURITY.md', 'composer.json'];

    private string $artifact;

    protected function setUp(): void
    {
        $artifact = tempnam(sys_get_temp_dir(), 'category-release-');
        self::assertNotFalse($artifact);
        self::assertTrue(unlink($artifact));
        self::assertTrue(mkdir($artifact));
        $this->artifact = $artifact;
    }

    protected function tearDown(): void
    {
        foreach (self::FILES as $file) {
            if (is_file($this->artifact . '/' . $file)) {
                unlink($this->artifact . '/' . $file);
            }
        }
        rmdir($this->artifact);
    }

    #[DataProvider('acceptedInstallCommandProvider')]
    public function testAcceptsOnlyTheExactCandidateInstallCommand(string $command, string $constraint): void
    {
        $this->writeArtifact(['README.md' => [self::INSTALL => $command]]);

        [$status, $output] = $this->verify();

        self::assertSame(0, $status, $output);
        self::assertSame($constraint, trim($output));
    }

    /** @return iterable<string, array{string, string}> */
    public static function acceptedInstallCommandProvider(): iterable
    {
        yield 'exact version' => [self::INSTALL, self::TARGET];
        yield 'exact version with RC stability' => [self::INSTALL . '@RC', self::TARGET . '@RC'];
        yield 'quoted package' => ["composer require 'maatify/php-category:9.8.7-rc.6@RC'", self::TARGET . '@RC'];
        yield 'continued line' => ["composer require \\\n    maatify/php-category:9.8.7-rc.6", self::TARGET];
    }

    #[DataProvider('acceptedBadgeProvider')]
    public function testAcceptsBadgeColorsAndTheCandidateChangelogAnchor(string $search, string $replacement): void
    {
        $this->writeArtifact(['README.md' => [$search => $replacement]]);

        [$status, $output] = $this->verify();

        self::assertSame(0, $status, $output);
    }

    /** @return iterable<string, array{string, string}> */
    public static function acceptedBadgeProvider(): iterable
    {
        yield 'named color' => ['-blue)', '-orange)'];
        yield 'hexadecimal color' => ['-blue)', '-8892BF)'];
        yield 'candidate anchor' => ['](CHANGELOG.md)', '](CHANGELOG.md#987-rc6)'];
    }

    #[DataProvider('rejectedPresentationProvider')]
    public function testRejectsPresentationThatDoesNotMatchTheCandidate(
        string $file,
        string $search,
        string $replacement,
        string $message,
    ): void {
        $this->writeArtifact([$file => [$search => $replacement]]);

        [$status, $output] = $this->verify();

        self::assertSame(1, $status, $output);
        self::assertStringContainsString($message, $output);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function rejectedPresentationProvider(): iterable
    {
        $install = 'exactly one Composer install command';
        $commands = [
            'extra package' => self::INSTALL . ' maatify/php-persistence:1.0.0-rc.1@RC',
            'extra package on a continued line' => self::INSTALL . " \\\n    maatify/php-persistence:1.0.0-rc.1@RC",
            'extra option' => self::INSTALL . ' --ignore-platform-reqs',
            'global option' => 'composer --no-plugins require maatify/php-category:9.8.7-rc.6',
            'second command' => self::INSTALL . "\n" . self::INSTALL . '@RC',
            'chained command' => self::INSTALL . ' && composer update',
            'another version' => 'composer require maatify/php-category:9.8.7-rc.5',
            'version prefix' => self::INSTALL . '1',
            'missing command' => 'See Packagist.',
        ];
        foreach ($commands as $name => $command) {
            yield 'install: ' . $name => ['README.md', self::INSTALL, $command, $install];
        }

        $heading = '## [' . self::TARGET . ']';
        yield 'dated candidate' => ['CHANGELOG.md', $heading, $heading . ' - 2026-12-24', 'undated candidate'];
        yield 'linked candidate' => ['CHANGELOG.md', $heading, $heading . "\n\n[9.8.7-rc.6]: https://example.invalid", 'links to the unpublished'];
        yield 'badge version suffix' => ['README.md', 'rc.6-blue', 'rc.6--wrong-blue', 'Version badge'];
        yield 'badge link suffix' => ['README.md', '](CHANGELOG.md)', '](CHANGELOG.md.bak)', 'Version badge'];
        yield 'badge link to another version' => ['README.md', '](CHANGELOG.md)', '](CHANGELOG.md#987-rc5)', 'Version badge'];
        yield 'published badge link' => ['README.md', '](CHANGELOG.md)', '](https://example.invalid)', 'Version badge'];
        yield 'install badge' => ['README.md', self::INSTALL, '[![Install](x)](y)' . "\n" . self::INSTALL, 'Install badge'];
        yield 'candidate missing from security policy' => ['SECURITY.md', 'v9.8.7-rc.6', 'v9.8.7-rc.5', 'SECURITY does not list'];
        yield 'claimed stable line' => ['SECURITY.md', '| None |', '| 9.8 |', 'Stable support line'];
        yield 'outdated persistence range' => ['composer.json', '^1.1', '^1.0', 'Persistence Stable range'];
    }

    public function testAcceptsAPreparedStableRelease(): void
    {
        $this->writeArtifact(self::STABLE_CHANGES);

        [$status, $output] = $this->verify(self::STABLE_TARGET);

        self::assertSame(0, $status, $output);
        self::assertSame(self::STABLE_TARGET, trim($output));
    }

    #[DataProvider('rejectedStablePresentationProvider')]
    public function testRejectsReleaseCandidateWordingForAStableRelease(
        string $file,
        string $search,
        string $replacement,
        string $message,
    ): void {
        $changes = self::STABLE_CHANGES;
        $changes[$file][$search] = $replacement;
        $this->writeArtifact($changes);

        [$status, $output] = $this->verify(self::STABLE_TARGET);

        self::assertSame(1, $status, $output);
        self::assertStringContainsString($message, $output);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function rejectedStablePresentationProvider(): iterable
    {
        $row = '| `v9.8.7-rc.6` | Prepared Release Candidate |';
        yield 'release candidate state' => ['SECURITY.md', $row, '| `v9.8.7` | Prepared Release Candidate |', 'Prepared Stable Release'];
        yield 'release candidate row' => ['SECURITY.md', $row, $row, 'Prepared Stable Release'];
        yield 'release candidate stability flag' => ['README.md', self::INSTALL, 'composer require maatify/php-category:9.8.7@RC', 'exactly one Composer install command'];
        yield 'release candidate command' => ['README.md', self::INSTALL, self::INSTALL, 'exactly one Composer install command'];
        yield 'release candidate badge' => ['README.md', 'v9.8.7--rc.6', 'v9.8.7--rc.6', 'Version badge'];
        yield 'release candidate section' => ['CHANGELOG.md', '## [9.8.7-rc.6]', '## [9.8.7-rc.6]', 'undated candidate'];
    }

    /** @param array<string, array<string, string>> $changes */
    private function writeArtifact(array $changes): void
    {
        $contents = [
            'CHANGELOG.md' => "# Changelog\n\n## [Unreleased]\n\n## [9.8.7-rc.6]\n\n## [1.0.0-rc.2] - 2026-11-15\n",
            'README.md' => "[![Version](https://img.shields.io/badge/Version-v9.8.7--rc.6-blue)](CHANGELOG.md)\n\n"
                . "```bash\n" . self::INSTALL . "\n```\n",
            'SECURITY.md' => "| `v9.8.7-rc.6` | Prepared Release Candidate |\n| Stable release lines | None |\n",
            'composer.json' => json_encode([
                'name' => 'maatify/php-category',
                'type' => 'library',
                'license' => 'proprietary',
                'require' => ['maatify/php-persistence' => '^1.1'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ];

        foreach ($contents as $file => $content) {
            foreach ($changes[$file] ?? [] as $search => $replacement) {
                self::assertSame(1, substr_count($content, $search));
                $content = str_replace($search, $replacement, $content);
            }
            self::assertNotFalse(file_put_contents($this->artifact . '/' . $file, $content));
        }
    }

    /** @return array{int, string} */
    private function verify(string $target = self::TARGET): array
    {
        $script = dirname(__DIR__, 3) . '/scripts/ci/check-release-presentation.sh';
        $command = implode(' ', array_map(escapeshellarg(...), ['bash', $script, $this->artifact, $target]));
        exec($command . ' 2>&1', $lines, $status);

        return [$status, implode("\n", $lines)];
    }
}
