<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = (new Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/config'])
    ->append([__FILE__]);

return (new Config())
    ->setRiskyAllowed(true)
    // Development runs on PHP 8.6, newer than the syntax PHP-CS-Fixer knows; CI also runs it on PHP 8.4.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        '@Symfony' => true,
        'declare_strict_types' => true,
    ])
    ->setFinder($finder);
