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

namespace jonasarts\SwissQrBill\Reference;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Internal\Checksum;

/**
 * The QR reference (QRR): 27 digits, the last one a Modulo 10 recursive check digit
 * (Implementation Guidelines 2.3, 4.2.2, element `Ref`; 2.12).
 */
final class QrReference
{
    /** Length of a QR reference, check digit included (IG 2.3, 4.2.2, element `Ref`). */
    public const int LENGTH = 27;

    /** Length of the part the check digit is computed over (IG 2.3, 4.2.2, element `Ref`). */
    private const int PAYLOAD_LENGTH = 26;

    private function __construct()
    {
    }

    /**
     * Build a QR reference from its payload and an optional prefix.
     *
     * The prefix - the reference prefix a bank may require for the account (FR-MDM BR-3) -
     * and the payload are joined, padded on the left with zeros to 26 digits, and followed
     * by the Modulo 10 recursive check digit (FR-INV BR-15; IG 2.3, 4.2.2, element `Ref`):
     * payload `12026000042` gives `000000000000000120260000428`, with prefix `123456`
     * `000000000123456120260000422`.
     *
     * The former rule of exactly six digits of banking customer identification is not part
     * of this library; it stays with the deprecated `BankingUtils` of `tcpdf2-bundle`.
     *
     * @param string $payload digits only
     * @param string $prefix  digits only; prefix and payload together at most 26 digits
     *
     * @throws InvalidArgumentException if prefix or payload contains anything but the digits
     *                                  0-9, if they are longer than 26 digits together, or
     *                                  if the reference would consist of zeros only
     */
    public static function generate(string $payload, string $prefix = ''): string
    {
        // a QR reference is numeric (IG 2.3, 4.2.2, element Ref; FR-MDM BR-3: the prefix is digits only)
        if (!Checksum::isDigits($prefix)) {
            throw new InvalidArgumentException('QR reference prefix must contain digits only');
        }

        if (!Checksum::isDigits($payload)) {
            throw new InvalidArgumentException('QR reference payload must contain digits only');
        }

        $number = $prefix.$payload;

        // 26 digits before the check digit (IG 2.3, 4.2.2, element Ref; FR-INV BR-15)
        if (strlen($number) > self::PAYLOAD_LENGTH) {
            throw new InvalidArgumentException(sprintf('QR reference prefix and payload must not exceed %d digits, got %d', self::PAYLOAD_LENGTH, strlen($number)));
        }

        // a QR reference must not consist of zeros only (IG 2.3, 2.12)
        if (self::isZero($number)) {
            throw new InvalidArgumentException('QR reference must not consist of zeros only');
        }

        // left-padded to 26 digits, then the Modulo 10 recursive check digit as the 27th (FR-INV BR-15)
        $number = str_pad($number, self::PAYLOAD_LENGTH, '0', \STR_PAD_LEFT);

        return $number.Checksum::mod10Recursive($number);
    }

    /**
     * The Modulo 10 recursive check digit of a digit string: the 27th digit of a QR
     * reference, computed over the first 26 (IG 2.3, 4.2.2, element `Ref`; FR-INV BR-15).
     *
     * For code that assembles the reference itself; {@see generate()} pads, checks and
     * appends the digit in one step.
     *
     * @param string $digits digits only
     *
     * @throws InvalidArgumentException if $digits contains anything but the digits 0-9
     */
    public static function checkDigit(string $digits): int
    {
        return Checksum::mod10Recursive($digits);
    }

    /**
     * Whether the reference is a valid QR reference: after removing whitespace
     * ({@see normalize()}), 27 digits whose last one is the Modulo 10 recursive check digit of
     * the first 26 (IG 2.3, 4.2.2, element `Ref`), and not zeros only (IG 2.3, 2.12).
     */
    public static function isValid(string $reference): bool
    {
        $reference = self::normalize($reference);

        // 27 numeric characters (IG 2.3, 4.2.2, element Ref)
        if (1 !== preg_match('/^[0-9]{27}$/D', $reference)) {
            return false;
        }

        // not zeros only (IG 2.3, 2.12) - "000...0" would otherwise pass, its check digit is 0
        if (self::isZero($reference)) {
            return false;
        }

        // the 27th digit is the Modulo 10 recursive check digit (IG 2.3, 4.2.2, element Ref)
        return (string) Checksum::mod10Recursive(substr($reference, 0, self::PAYLOAD_LENGTH)) === $reference[self::PAYLOAD_LENGTH];
    }

    /**
     * The reference without any whitespace, as it is encoded (IG 2.3, 4.2.2, element `Ref`):
     * a reference copied from a printed bill is grouped in blocks of five (IG 2.3, 3.5.4).
     */
    public static function normalize(string $reference): string
    {
        return ReferenceType::normalize($reference);
    }

    /**
     * Whether a digit string consists of zeros only.
     */
    private static function isZero(string $digits): bool
    {
        return '' === trim($digits, '0');
    }
}
