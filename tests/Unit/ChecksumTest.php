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
use jonasarts\SwissQrBill\Internal\Checksum;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The string modulo 97 of ISO 7064 MOD 97-10 (ISO 11649, ISO 13616), reduced one
 * character at a time without bcmath (prerequisite QB, E-QB5). The Modulo 10 vectors are in QrReferenceTest.
 */
final class ChecksumTest extends TestCase
{
    private const int SEED = 20261212;

    private const string ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Known remainders: an IBAN rearranged per ISO 13616 leaves 1 (FR-MDM AK1 example),
     * the FR-INV BR-15 Creditor Reference rearranged leaves 1, and single letters count as
     * their two-digit values.
     */
    public function testKnownRemainders(): void
    {
        $this->assertSame(1, Checksum::mod97('00762011623852957CH93'));
        $this->assertSame(1, Checksum::mod97('12026000042RF37'));
        $this->assertSame(0, Checksum::mod97(''));
        $this->assertSame(10, Checksum::mod97('A'));
        $this->assertSame(35, Checksum::mod97('Z'));
        $this->assertSame(0, Checksum::mod97('97'));
        // 10^96 ≡ 1 (mod 97) by Fermat, so 96 nines are 10^96 - 1 ≡ 0
        $this->assertSame(0, Checksum::mod97(str_repeat('9', 96)));
    }

    /**
     * Swept against plain integer arithmetic: 10 000 pseudo-random strings of A-Z and 0-9
     * (seeded) that expand to at most 18 digits, so the oracle fits a 64-bit integer.
     * The stepwise reduction has to agree on every one.
     */
    public function testRemainderMatchesIntegerArithmetic(): void
    {
        $random = new Randomizer(new Mt19937(self::SEED));

        for ($n = 0; $n < 10000; ++$n) {
            $value = '';
            $digits = '';

            while (true) {
                $char = self::ALPHABET[$random->getInt(0, 35)];
                $expanded = ctype_digit($char) ? $char : (string) (ord($char) - 55);

                if (\strlen($digits.$expanded) > 18) {
                    break;
                }

                $value .= $char;
                $digits .= $expanded;
            }

            $this->assertSame((int) $digits % 97, Checksum::mod97($value), $value);
        }
    }

    /**
     * Long inputs beyond any integer: 10^k mod 97 for k = 0 ... 60.
     */
    public function testPowersOfTenBeyondIntegerRange(): void
    {
        $expected = 1;

        for ($k = 0; $k <= 60; ++$k) {
            $this->assertSame($expected, Checksum::mod97('1'.str_repeat('0', $k)), '10^'.$k);
            $expected = ($expected * 10) % 97;
        }
    }

    /**
     * Only the digits 0-9 and the letters A-Z are defined (ISO 7064 MOD 97-10 with the
     * ISO 11649 letter values). Swept over all 256 bytes at every position of a valid input;
     * lower case is not upper-cased here - the callers do that.
     */
    public function testOnlyDigitsAndUpperCaseLettersAreAccepted(): void
    {
        $valid = 'AB12';
        $rejected = 0;

        foreach (range(0, 255) as $byte) {
            $char = \chr($byte);
            $allowed = 1 === preg_match('/^[0-9A-Z]$/D', $char);

            for ($i = 0; $i <= \strlen($valid); ++$i) {
                try {
                    Checksum::mod97(substr($valid, 0, $i).$char.substr($valid, $i));
                    $this->assertTrue($allowed, 'byte '.$byte.' was accepted');
                } catch (InvalidArgumentException $e) {
                    $this->assertFalse($allowed, 'byte '.$byte.' was rejected');
                    $this->assertSame('The modulo 97 remainder is only defined for the digits 0-9 and the letters A-Z', $e->getMessage());
                    ++$rejected;
                }
            }
        }

        $this->assertSame((256 - 36) * 5, $rejected);
    }
}
