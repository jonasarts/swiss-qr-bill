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
use jonasarts\SwissQrBill\Party\CountryCode;
use PHPUnit\Framework\TestCase;

/**
 * The country code check (Implementation Guidelines 2.3, 4.2.2, element Ctry).
 *
 * The first three tests are moved from tcpdf2-bundle 8.5.1 (DtoTest, the Address DTO's
 * country check); the sweep is new.
 */
final class CountryCodeTest extends TestCase
{
    public function testAddressNormalisesCountryCodeToUppercase(): void
    {
        $countryCode = new CountryCode('ch');

        $this->assertSame('CH', $countryCode->value);
    }

    public function testAddressRejectsTooLongCountryCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CountryCode('CHE');
    }

    public function testAddressRejectsNonAlphaCountryCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CountryCode('C1');
    }

    /**
     * Swept over every pair of ASCII bytes 0x00-0x7F: exactly the pairs of letters are
     * accepted, upper-cased; every other pair is rejected with the bundle's message.
     * Lengths other than two are rejected as well, the empty string included.
     *
     * Bytes 0x80-0xFF are left out on purpose. ctype_alpha() classifies them by the
     * platform's LC_CTYPE table: under PHP's default "C.UTF-8" macOS takes e.g. 0xAA for a
     * letter, glibc does not. The check is moved from tcpdf2-bundle 8.5.1 unchanged, so
     * it keeps that behaviour (lenient mode, decision E-QB4); a strict check is QB.5's.
     */
    public function testExactlyTwoAsciiLettersAreAccepted(): void
    {
        $expected = [];
        $actual = [];

        for ($first = 0; $first <= 0x7F; ++$first) {
            for ($second = 0; $second <= 0x7F; ++$second) {
                $code = \chr($first).\chr($second);
                $expected[bin2hex($code)] = 1 === preg_match('/^[A-Za-z]{2}$/D', $code)
                    ? strtoupper($code)
                    : sprintf('Country code "%s" is not ISO-3166 alpha-2', $code);

                try {
                    $actual[bin2hex($code)] = (new CountryCode($code))->value;
                } catch (InvalidArgumentException $e) {
                    $actual[bin2hex($code)] = $e->getMessage();
                }
            }
        }

        $this->assertSame($expected, $actual);
        $this->assertCount(52 * 52, array_filter($expected, static fn (string $result): bool => 2 === \strlen($result)));

        foreach (['', 'C', 'CHE', 'CHCH', 'C1H'] as $code) {
            try {
                new CountryCode($code);
                $this->fail(sprintf('"%s" was accepted', $code));
            } catch (InvalidArgumentException $e) {
                $this->assertSame(sprintf('Country code "%s" is not ISO-3166 alpha-2', $code), $e->getMessage());
            }
        }
    }
}
