<?php

declare(strict_types=1);

namespace Maatify\Category\Tests\Unit\Tooling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the published package verifier without network access.
 *
 * Substitutes for git clone, curl, and Composer serve a disposable release. Git, jq, and the verifier are real.
 */
final class PublishedPackageVerifierTest extends TestCase
{
    private const string PASSED = 'Mechanical verification passed';

    /** Builds a release, its retained evidence, the registry metadata, and the content that Composer will deliver. */
    private const string FIXTURE = <<<'BASH'
        mkdir -p upstream/docs/{guides,decisions} upstream/examples upstream/schema upstream/src evidence bin tmp
        cd upstream
        git init -q
        for file in CATEGORY_PACKAGE_REFERENCE.md CHANGELOG.md CODE_OF_CONDUCT.md CONTRIBUTING.md LICENSE README.md \
            SECURITY.md composer.json docs/decisions/DECISIONS_INDEX.md docs/guides/PACKAGE_ARCHIVE_VERIFICATION.md \
            docs/guides/USAGE_GUIDE.md examples/README.md examples/category-workflow.php llms.txt schema/category.sql \
            src/Category.php src/Content.php; do
            printf 'content of %s\n' "$file" > "$file"
        done
        printf 'development only\n' > AGENTS.md
        printf '/AGENTS.md export-ignore\n/.gitattributes export-ignore\n' > .gitattributes
        BEFORE_COMMIT
        git add -A
        git commit -q -m release
        git tag v9.8.7
        commit=$(git rev-parse HEAD)
        cd ..
        publish() {
            rm -rf delivered
            mkdir delivered
            git -C upstream archive "$commit" | tar -xf - -C delivered
            (cd delivered && find . -type f -exec shasum -a 256 {} +) > evidence/git.sha256
            cp evidence/git.sha256 evidence/composer.sha256
        }
        publish
        jq -n --arg commit "$commit" '{version: "v9.8.7", commit: $commit,
            acceptance: {result: "PASS", reference: "https://example.invalid/acceptance"}}' > evidence/qualification.json
        jq -n --arg commit "$commit" '{version: "v9.8.7", source: {type: "git", reference: $commit}, dist: {type: "zip",
            url: ("https://api.github.com/repos/Maatify-ltd/php-category/zipball/" + $commit), reference: $commit}}' > record.json
        jq '{packages: {"maatify/php-category": [{version: "v9.8.6"}, .]}}' record.json > registry.json
        jq '{packages: [. + {name: "maatify/php-category", "installation-source": "dist",
            "install-path": "../maatify/php-category"}]}' record.json > installed.json

        cat > bin/git <<SH
        #!/usr/bin/env bash
        root=\$(cd "\$(dirname "\$0")/.." && pwd -P)
        for argument; do
            shift
            [[ "\$argument" != https://github.com/Maatify-ltd/php-category.git ]] || argument="\$root/upstream"
            set -- "\$@" "\$argument"
        done
        exec "$(command -v git)" "\$@"
        SH
        cat > bin/curl <<SH
        #!/usr/bin/env bash
        cat "\$(dirname "\$0")/../registry.json"
        SH
        cat > bin/composer <<SH
        #!/usr/bin/env bash
        root=\$(cd "\$(dirname "\$0")/.." && pwd -P)
        case " \$* " in
            *' require '*)
                touch "\$root/installation-started"
                mkdir -p vendor/composer vendor/maatify
                cp -R "\$root/delivered" vendor/maatify/php-category
                cp "\$root/installed.json" vendor/composer/installed.json
                ;;
        esac
        SH
        chmod +x bin/git bin/curl bin/composer
        printf '%s' "$commit" > commit
        BASH;

    /** @var array<string, string> Prepared releases by the change made before their commit */
    private static array $releases = [];

    private string $workspace;

    public static function tearDownAfterClass(): void
    {
        foreach (self::$releases as $release) {
            exec('rm -rf -- ' . escapeshellarg($release));
        }
        self::$releases = [];
    }

    protected function setUp(): void
    {
        $this->workspace = self::createDirectory();
    }

    protected function tearDown(): void
    {
        exec('rm -rf -- ' . escapeshellarg($this->workspace));
    }

    public function testAcceptsTheExactQualifiedPackage(): void
    {
        [$status, $output] = $this->verify(':');

        self::assertSame(0, $status, $output);
        self::assertStringContainsString(self::PASSED, $output);
        self::assertStringNotContainsString('NOT PASS', $output);
    }

    public function testRequiresTheSameDistributionContentAsTheArchiveCheck(): void
    {
        $lists = [];
        foreach (['check-package-archives.sh', 'verify-published-package.sh'] as $script) {
            $source = file_get_contents(dirname(__DIR__, 3) . '/scripts/ci/' . $script);
            self::assertNotFalse($source);
            self::assertSame(2, preg_match_all('/^required_(?:paths|files)=\(\n.*?^\)$/ms', $source, $matches));
            $lists[] = $matches[0];
        }

        self::assertSame($lists[0], $lists[1]);
    }

    public function testReportsTheAuditSeparately(): void
    {
        [$status, $output] = $this->verify("sed -i.bak 's/^esac\$/    *\" audit \"*) exit 4 ;;\\nesac/' bin/composer");

        self::assertSame(4, $status, $output);
        self::assertStringContainsString(self::PASSED, $output);
        self::assertStringNotContainsString('NOT PASS', $output);
    }

    /** @param 'channel'|'undetermined' $cause */
    #[DataProvider('rejectedBeforeInstallationProvider')]
    public function testStopsBeforeTheInstallation(string $change, string $cause, string $message): void
    {
        [$status, $output] = $this->verify($change);

        $this->assertNotPass($status, $output, $cause, $message);
        self::assertFileDoesNotExist($this->workspace . '/installation-started');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function rejectedBeforeInstallationProvider(): iterable
    {
        $accepted = 'does not record an accepted';
        yield 'missing evidence' => ['rm -r evidence', 'undetermined', 'evidence directory is missing'];
        yield 'missing Git archive hashes' => ['rm evidence/git.sha256', 'undetermined', 'Missing qualification evidence'];
        yield 'missing Composer archive hashes' => ['rm evidence/composer.sha256', 'undetermined', 'Missing qualification evidence'];
        yield 'incomplete archive hashes' => [
            "sed -i.bak '\$d' evidence/composer.sha256",
            'undetermined',
            'composer archive hashes do not match',
        ];
        yield 'evidence of another version' => ["edit evidence/qualification.json '.version = \"v9.8.6\"'", 'undetermined', $accepted];
        yield 'evidence of another commit' => [
            "edit evidence/qualification.json '.commit = \"" . str_repeat('a', 40) . "\"'",
            'undetermined',
            $accepted,
        ];
        yield 'failed acceptance' => ["edit evidence/qualification.json '.acceptance.result = \"UNRESOLVED\"'", 'undetermined', $accepted];
        yield 'missing acceptance reference' => ["edit evidence/qualification.json 'del(.acceptance.reference)'", 'undetermined', $accepted];
        $ambiguous = 'not one unambiguous JSON document';
        yield 'second qualification document' => [
            'cat evidence/qualification.json evidence/qualification.json > two && mv two evidence/qualification.json',
            'undetermined',
            $ambiguous,
        ];
        yield 'repeated qualification key' => [
            "sed -i.bak '1s/{/{\"commit\": \"other\",/' evidence/qualification.json",
            'undetermined',
            $ambiguous,
        ];
        yield 'missing tag' => ['git -C upstream tag -d v9.8.7', 'undetermined', 'is missing'];
        yield 'moved tag' => [
            'git -C upstream commit -q --allow-empty -m later && git -C upstream tag -f v9.8.7',
            'undetermined',
            'instead of the qualified commit',
        ];

        $records = '.packages["maatify/php-category"]';
        $record = 'does not deliver the archive of the qualified commit';
        yield 'version absent from the metadata' => ["edit registry.json 'del(" . $records . "[1])'", 'channel', 'has no record'];
        yield 'conflicting record' => [
            "edit registry.json '" . $records . " |= . + [.[1] | .dist.reference = \"other\"]'",
            'channel',
            'more than one record',
        ];
        yield 'conflicting record without the version prefix' => [
            "edit registry.json '" . $records . " |= . + [.[1] | .version = \"9.8.7\"]'",
            'channel',
            'more than one record',
        ];
        yield 'another distribution commit' => ["edit registry.json '" . $records . "[1].dist.reference = \"other\"'", 'channel', $record];
        yield 'another distribution address' => ["edit registry.json '" . $records . "[1].dist.url = \"https://example.invalid\"'", 'channel', $record];
        yield 'another source commit' => ["edit registry.json '" . $records . "[1].source.reference = \"other\"'", 'channel', $record];
        yield 'source only' => ["edit registry.json 'del(" . $records . "[1].dist)'", 'channel', $record];
        yield 'invalid metadata' => ['echo invalid > registry.json', 'undetermined', $ambiguous];
        yield 'second metadata document' => [
            "jq '.packages = {}' registry.json > two && cat registry.json >> two && mv two registry.json",
            'undetermined',
            $ambiguous,
        ];
        yield 'failed Composer setup' => ["printf '#!/bin/sh\\nexit 2\\n' > bin/composer", 'undetermined', 'exit status 2'];
        yield 'failed archive extraction' => ["printf '#!/bin/sh\\nexit 3\\n' > bin/tar && chmod +x bin/tar", 'undetermined', 'exit status 3'];
    }

    #[DataProvider('rejectedInstallationProvider')]
    public function testClassifiesAnotherDeliveryAsAChannelFault(string $change, string $message): void
    {
        [$status, $output] = $this->verify($change);

        $this->assertNotPass($status, $output, 'channel', $message);
        self::assertFileExists($this->workspace . '/installation-started');
    }

    /** @return iterable<string, array{string, string}> */
    public static function rejectedInstallationProvider(): iterable
    {
        $record = 'did not record one dist installation';
        yield 'source fallback' => ["edit installed.json '.packages[0].\"installation-source\" = \"source\"'", $record];
        yield 'another installed version' => ["edit installed.json '.packages[0].version = \"v9.8.6\"'", $record];
        yield 'another installed commit' => ["edit installed.json '.packages[0].dist.reference = \"other\"'", $record];
        yield 'contradictory source commit' => ["edit installed.json '.packages[0].source.reference = \"other\"'", $record];
        yield 'source missing after the installation' => [
            "edit installed.json 'del(.packages[0].source)'",
            'differs from the package metadata',
        ];
        yield 'conflicting installed record' => ["edit installed.json '.packages += [.packages[0] | .version = \"v9.8.6\"]'", $record];
        yield 'address changed after the metadata was read' => [
            "edit installed.json '.packages[0].dist.url = \"https://example.invalid\"'",
            'differs from the package metadata',
        ];

        $entries = 'installed entries differ';
        yield 'missing file' => ['rm delivered/llms.txt', $entries];
        yield 'extra file' => ['touch delivered/extra.txt', $entries];
        yield 'development governance file' => ['cp upstream/AGENTS.md delivered/', $entries];
        yield 'link to identical content' => ['mv delivered/README.md . && ln -s "$PWD/README.md" delivered/README.md', $entries];
        yield 'linked directory with identical content' => ['mv delivered/src . && ln -s "$PWD/src" delivered/src', $entries];
        yield 'changed file' => ['echo changed >> delivered/README.md', 'installed files differ'];
    }

    #[DataProvider('ambiguousInstallationProvider')]
    public function testDoesNotAssignACauseToAnUnreadableInstallationRecord(string $change): void
    {
        [$status, $output] = $this->verify($change);

        $this->assertNotPass($status, $output, 'undetermined', 'installation record is not one unambiguous JSON document');
    }

    /** @return iterable<string, array{string}> */
    public static function ambiguousInstallationProvider(): iterable
    {
        yield 'contradictory document before the valid one' => [
            "jq '.packages[0].dist.reference = \"other\"' installed.json > two && cat installed.json >> two && mv two installed.json",
        ];
        yield 'repeated key' => ["sed -i.bak '1s/{/{\"packages\": [],/' installed.json"];
        yield 'empty record' => [': > installed.json'];
    }

    #[DataProvider('faultyContentProvider')]
    public function testClassifiesFaultyPublishedContent(string $beforeCommit, string $message): void
    {
        [$status, $output] = $this->verify(':', $beforeCommit);

        $this->assertNotPass($status, $output, 'content', $message);
    }

    /** @return iterable<string, array{string, string}> */
    public static function faultyContentProvider(): iterable
    {
        yield 'development governance file' => ["printf '/.gitattributes export-ignore\\n' > .gitattributes", 'governance file: AGENTS.md'];
        yield 'missing required file' => ['rm llms.txt', 'missing a required path: llms.txt'];
        yield 'missing runtime' => ['rm -r src', 'missing a required path: src'];
        yield 'missing runnable example' => ['rm examples/category-workflow.php', 'missing a required file: examples/category-workflow.php'];
        yield 'excluded runtime file' => [
            "printf '/src/Content.php export-ignore\\n' >> .gitattributes",
            'missing a required file: src/Content.php',
        ];
        yield 'link' => ['ln -s README.md link.md', 'not a file or a directory'];
    }

    #[DataProvider('unavailableProvider')]
    public function testRequestsANewPublicationStateCheckOnlyWhenAvailabilityIsInDoubt(string $change, bool $inDoubt): void
    {
        [$status, $output] = $this->verify($change);

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('NOT PASS', $output);
        self::assertSame($inDoubt, str_contains($output, 'Publication State: RE-VERIFY'), $output);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function unavailableProvider(): iterable
    {
        yield 'metadata unavailable' => ["printf '#!/bin/sh\\nexit 22\\n' > bin/curl", true];
        yield 'installation failed' => [
            "printf '#!/bin/sh\\ncase \" \$* \" in *\" require \"*) exit 2 ;; esac\\n' > bin/composer",
            true,
        ];
        yield 'changed file' => ['echo changed >> delivered/README.md', false];
    }

    private function assertNotPass(int $status, string $output, string $cause, string $message): void
    {
        self::assertSame(1, $status, $output);
        self::assertStringContainsString("Published Artifact Verification: NOT PASS\nCause: " . $cause . "\n", $output);
        self::assertStringContainsString($message, $output);
        self::assertStringNotContainsString(self::PASSED, $output);
    }

    /** @return array{int, string} */
    private function verify(string $change, string $beforeCommit = ':'): array
    {
        if (!isset(self::$releases[$beforeCommit])) {
            self::$releases[$beforeCommit] = self::createDirectory();
            $fixture = str_replace('BEFORE_COMMIT', $beforeCommit, self::FIXTURE);
            [$status, $output] = self::bash(self::$releases[$beforeCommit], "set -euo pipefail\n" . $fixture);
            self::assertSame(0, $status, 'The release fixture failed: ' . $output);
        }

        [$status, $output] = self::bash($this->workspace, "set -euo pipefail\n"
            . 'cp -R ' . escapeshellarg(self::$releases[$beforeCommit]) . "/. .\n"
            . "edit() { jq \"\$2\" \"\$1\" > edited.json && mv edited.json \"\$1\"; }\n" . $change);
        self::assertSame(0, $status, 'The fixture change failed: ' . $output);

        return self::bash($this->workspace, 'PATH="$PWD/bin:$PATH" TMPDIR="$PWD/tmp" bash '
            . escapeshellarg(dirname(__DIR__, 3) . '/scripts/ci/verify-published-package.sh')
            . ' v9.8.7 "$(cat commit)" evidence');
    }

    private static function createDirectory(): string
    {
        $directory = tempnam(sys_get_temp_dir(), 'category-published-');
        self::assertNotFalse($directory);
        self::assertTrue(unlink($directory));
        self::assertTrue(mkdir($directory));

        return $directory;
    }

    /** @return array{int, string} */
    private static function bash(string $directory, string $script): array
    {
        $file = $directory . '/script.sh';
        self::assertNotFalse(file_put_contents($file, $script));
        exec('cd ' . escapeshellarg($directory)
            . ' && env -i PATH="$PATH" HOME="$PWD" GIT_CONFIG_NOSYSTEM=1'
            . ' GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.invalid'
            . ' GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.invalid bash script.sh 2>&1', $lines, $status);
        self::assertTrue(unlink($file));

        return [$status, implode("\n", $lines)];
    }
}
