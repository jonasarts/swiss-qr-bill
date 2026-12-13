<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/swiss-qr-bill package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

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
