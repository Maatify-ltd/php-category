<?php

declare(strict_types=1);

$expectedMinor = $argv[1] ?? '';

printf("Actual PHP version: %s\n", PHP_VERSION);

if (preg_match('/\A[0-9]+\.[0-9]+\z/', $expectedMinor) !== 1) {
    fwrite(STDERR, "Usage: php scripts/ci/check-php-interpreter.php <major.minor>\n");
    exit(2);
}

$actualMinor = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
$stable = preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', PHP_VERSION) === 1;
if (!$stable || $actualMinor !== $expectedMinor) {
    fprintf(STDERR, "Expected a Stable PHP %s interpreter.\n", $expectedMinor);
    exit(1);
}

printf("Stable PHP %s interpreter verification: PASS\n", $expectedMinor);
