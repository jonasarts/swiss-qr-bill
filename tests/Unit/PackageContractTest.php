<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guards the runtime dependency contract (E-QB5): the package requires only
 * php, ext-ctype and ext-mbstring - no other runtime package, ever.
 */
final class PackageContractTest extends TestCase
{
    public function testRuntimeRequirementsAreExactlyPhpCtypeAndMbstring(): void
    {
        $json = file_get_contents(__DIR__.'/../../composer.json');
        self::assertIsString($json, 'composer.json must be readable');

        $composer = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertArrayHasKey('require', $composer);
        self::assertIsArray($composer['require']);

        $packages = array_keys($composer['require']);
        sort($packages);

        self::assertSame(['ext-ctype', 'ext-mbstring', 'php'], $packages);
    }
}
