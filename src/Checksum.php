<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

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
    private const MOD10_TABLE = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5];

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
