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

namespace jonasarts\SwissQrBill\Internal;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;

/**
 * Check digit algorithms of the QR-bill.
 *
 * @internal
 */
final class Checksum
{
    /**
     * Carry table of the recursive Modulo 10 algorithm.
     */
    private const array MOD10_TABLE = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5];

    /**
     * The characters of ISO 7064 MOD 97-10 as used by ISO 11649 and ISO 13616; the
     * position is the value (A = 10 ... Z = 35).
     */
    private const string MOD97_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private function __construct()
    {
    }

    /**
     * The Modulo 10 recursive check digit of a digit string - the 27th position of a QR
     * reference (Implementation Guidelines 2.3, 4.2.2, element `Ref`).
     *
     * @throws InvalidArgumentException if $number contains anything but the digits 0-9
     */
    public static function mod10Recursive(string $number): int
    {
        if (!self::isDigits($number)) {
            throw new InvalidArgumentException('The modulo 10 check digit is only defined for digits');
        }

        $next = 0;

        for ($i = 0; $i < strlen($number); ++$i) {
            $next = self::MOD10_TABLE[($next + (int) substr($number, $i, 1)) % 10];
        }

        return (10 - $next) % 10;
    }

    /**
     * The remainder modulo 97 of an alphanumeric string read as one number, with each
     * letter replaced by two digits (A = 10 ... Z = 35) - the arithmetic of ISO 7064
     * MOD 97-10, shared by the Creditor Reference (ISO 11649) and the IBAN (ISO 13616).
     *
     * The number is far too long for an integer, so it is reduced one character at a time:
     * the carried remainder (at most 96) is shifted by one digit for a digit and by two for
     * a letter, which stays far below 2^31. No bcmath (prerequisite QB, E-QB5).
     *
     * @return int<0, 96>
     *
     * @throws InvalidArgumentException if $value contains anything but 0-9 and A-Z
     */
    public static function mod97(string $value): int
    {
        $remainder = 0;

        for ($i = 0; $i < strlen($value); ++$i) {
            // ISO 7064 MOD 97-10 / ISO 11649: a digit is its value, a letter two digits, A = 10 ... Z = 35
            $number = strpos(self::MOD97_ALPHABET, $value[$i]);

            if (false === $number) {
                throw new InvalidArgumentException('The modulo 97 remainder is only defined for the digits 0-9 and the letters A-Z');
            }

            $remainder = ($remainder * ($number < 10 ? 10 : 100) + $number) % 97;
        }

        return $remainder;
    }

    /**
     * Whether the string consists of ASCII digits only; the empty string does.
     *
     * Not ctype_digit() (false for ''), and the "D" modifier, because "$" alone also matches
     * before a trailing newline.
     */
    public static function isDigits(string $value): bool
    {
        return 1 === preg_match('/^[0-9]*$/D', $value);
    }
}
