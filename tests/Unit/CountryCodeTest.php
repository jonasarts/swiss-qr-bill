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
    /**
     * Locales whose LC_CTYPE classifies bytes 0x80-0xFF differently, tried when installed.
     */
    private const array LOCALES = ['C.UTF-8', 'de_DE.UTF-8', 'de_DE.ISO8859-1', 'de_DE.ISO-8859-1'];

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
     * accepted, upper-cased; every other pair is rejected with the bundle's message, the
     * code quoted with its control characters and backslash escaped. Lengths other than
     * two are rejected as well, the empty string included. Bytes 0x80-0xFF are swept in
     * {@see testOnlyAsciiLettersAreAcceptedUnderEveryLocale()}.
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
                    : sprintf('Country code "%s" is not ISO-3166 alpha-2', self::quoted($code));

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
                $this->assertSame(sprintf('Country code "%s" is not ISO-3166 alpha-2', self::quoted($code)), $e->getMessage());
            }
        }
    }

    /**
     * Swept over every pair of bytes 0x80-0xFF and every such byte next to an ASCII
     * letter, under the process locale and every locale of {@see LOCALES} that is
     * installed: none is accepted (IG 2.3, 4.2.2, Ctry: ISO 3166-1 alpha-2, which is
     * ASCII). The pairs of ASCII bytes are swept above.
     *
     * ctype_alpha() follows LC_CTYPE: under PHP's default "C.UTF-8" macOS took bytes such
     * as 0xC3 0xAA ("ê") for two letters, so the check accepted a code that is no
     * ISO 3166-1 code and not even ASCII.
     */
    public function testOnlyAsciiLettersAreAcceptedUnderEveryLocale(): void
    {
        $previous = (string) setlocale(\LC_CTYPE, '0');
        $codes = [];
        for ($high = 0x80; $high <= 0xFF; ++$high) {
            foreach (['A', 'z', ...array_map(\chr(...), range(0x80, 0xFF))] as $other) {
                $codes[\chr($high).$other] = true;
                $codes[$other.\chr($high)] = true;
            }
        }

        try {
            foreach (['', ...self::LOCALES] as $locale) {
                if ('' !== $locale && false === setlocale(\LC_CTYPE, $locale)) {
                    continue;
                }

                $accepted = [];
                foreach (array_keys($codes) as $code) {
                    try {
                        new CountryCode((string) $code);
                        $accepted[] = bin2hex((string) $code);
                    } catch (InvalidArgumentException) {
                    }
                }

                $this->assertSame([], $accepted, sprintf('LC_CTYPE "%s"', (string) setlocale(\LC_CTYPE, '0')));
            }
        } finally {
            setlocale(\LC_CTYPE, $previous);
        }
    }

    /**
     * An ASCII code as the message quotes it: printable characters as they are, the
     * backslash doubled, control characters as `\u{XXXX}`.
     */
    private static function quoted(string $code): string
    {
        return implode('', array_map(
            static fn (string $byte): string => match (true) {
                '\\' === $byte => '\\\\',
                \ord($byte) >= 0x20 && \ord($byte) <= 0x7E => $byte,
                default => sprintf('\u{%04X}', \ord($byte)),
            },
            '' === $code ? [] : str_split($code),
        ));
    }
}
