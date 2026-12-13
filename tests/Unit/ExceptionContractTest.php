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

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Exception\SwissQrBillException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * The library throws only its own exceptions, all under one base interface (CLAUDE.md;
 * prerequisite QB, README §5a "Qualität").
 */
final class ExceptionContractTest extends TestCase
{
    private const string SRC = __DIR__.'/../../src';

    /**
     * The library's InvalidArgumentException is caught as the base interface and, as
     * tcpdf2-bundle 8.5.1 threw the SPL exception for the same inputs, as that one too.
     */
    public function testInvalidArgumentExceptionImplementsTheBaseInterface(): void
    {
        $exception = new ReflectionClass(InvalidArgumentException::class);

        $this->assertTrue($exception->implementsInterface(SwissQrBillException::class));
        $this->assertTrue($exception->isSubclassOf(\InvalidArgumentException::class));
    }

    /**
     * The strict mode's rejection is caught the same ways (QB.5).
     */
    public function testInvalidQrBillImplementsTheBaseInterface(): void
    {
        $exception = new ReflectionClass(InvalidQrBillException::class);

        $this->assertTrue($exception->implementsInterface(SwissQrBillException::class));
        $this->assertTrue($exception->isSubclassOf(\InvalidArgumentException::class));
        $this->assertTrue($exception->isFinal());
    }

    /**
     * Swept over every PHP file in src/: each class thrown resolves, through the file's
     * imports, to a class that implements the base interface. A thrown SPL exception, or
     * \Exception itself, fails here.
     */
    public function testEveryThrownExceptionImplementsTheBaseInterface(): void
    {
        $throws = 0;

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SRC, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());
            preg_match('/^namespace\s+([^;]+);/m', $code, $namespace);
            preg_match_all('/^use\s+([^;\s]+)(?:\s+as\s+(\w+))?;/m', $code, $uses, \PREG_SET_ORDER);
            preg_match_all('/\bthrow\s+new\s+(\\\\?[\w\\\\]+)/', $code, $thrown);

            $imports = [];
            foreach ($uses as $use) {
                $imports[$use[2] ?? substr(strrchr('\\'.$use[1], '\\') ?: '', 1)] = $use[1];
            }

            foreach ($thrown[1] as $class) {
                $resolved = match (true) {
                    str_starts_with($class, '\\') => substr($class, 1),
                    isset($imports[$class]) => $imports[$class],
                    default => ($namespace[1] ?? '').'\\'.$class,
                };

                $this->assertTrue(
                    is_subclass_of($resolved, SwissQrBillException::class),
                    sprintf('%s throws %s, which does not implement %s', $file->getFilename(), $resolved, SwissQrBillException::class),
                );
                ++$throws;
            }
        }

        // the sweep has to see the throw sites, or it proves nothing
        $this->assertGreaterThanOrEqual(10, $throws);
    }
}
