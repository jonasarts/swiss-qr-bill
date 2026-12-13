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
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * Class finality convention (CLAUDE.md): every concrete class in src/ is final, or
 * marked @final (it becomes final in the next major). Unlike the bundles, the library
 * has no extension point, so there is no list of exceptions.
 */
final class FinalityConventionTest extends TestCase
{
    public function testEveryConcreteClassIsFinalOrMarkedFinal(): void
    {
        $src = __DIR__.'/../../src';
        $checked = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen($src) + 1, -4);
            $class = 'jonasarts\SwissQrBill\\'.str_replace('/', '\\', $relative);

            if (!class_exists($class) || enum_exists($class)) {
                continue; // interface, trait or enum
            }

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            $checked[] = $class;

            $this->assertTrue(
                $reflection->isFinal() || 1 === preg_match('/^\s*\*\s*@final\b/m', (string) $reflection->getDocComment()),
                $class.' must be final or marked @final',
            );
        }

        // The sweep must actually have seen the classes in the root and in a sub-namespace.
        $this->assertContains('jonasarts\SwissQrBill\QrBill', $checked);
        $this->assertContains('jonasarts\SwissQrBill\Account\Iban', $checked);
    }
}
