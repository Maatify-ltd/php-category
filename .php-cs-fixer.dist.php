<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = Finder::create()
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/examples',
        __DIR__ . '/tests',
        __DIR__ . '/scripts/ci',
    ])
    ->append([__FILE__])
    ->exclude(['vendor']);

return (new Config())
    ->setRiskyAllowed(false)
    // Contributors can run PHP minors newer than the fixer declares. The code stays PHP 8.4 syntax.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules([
        '@PER-CS3x0' => true,
    ])
    ->setFinder($finder)
    ->setUsingCache(false);
