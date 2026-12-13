<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    // PHP 8.3 language level: the package supports PHP >= 8.3, so no 8.4-only
    // syntax (e.g. `new Foo()->bar()` without parentheses) may be introduced.
    ->withPhpSets(php83: true)
    // Generic quality / dead-code / coding-style sets.
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
    )
    // The PHPUnit set is applied automatically based on the installed version once
    // the optional extension package (rector/rector-phpunit) is present; harmless
    // no-op otherwise.
    ->withComposerBased(
        phpunit: true,
    )
    // The PHPUnit set follows the *installed* PHPUnit, but the tests have to run on
    // every line the package accepts - 12 and 13, because 12 is the newest that
    // still runs on PHP 8.3. Renaming a call to an API the floor does not have would
    // turn the 8.3 jobs red: e.g. expectExceptionMessage() is rewritten to
    // expectExceptionMessageIsOrContains(), which only PHPUnit 13 has.
    ->withSkip([
        RenameMethodRector::class => [__DIR__ . '/tests'],
    ]);
