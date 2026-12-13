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

namespace jonasarts\SwissQrBill\Account;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Format;
use jonasarts\SwissQrBill\Internal\Checksum;

/**
 * The account of a QR-bill: a Swiss or Liechtenstein IBAN, which may be a QR-IBAN.
 *
 * Only IBANs with the country code CH or LI, 21 characters long, are permitted
 * (Implementation Guidelines 2.3, 4.2.2, element `IBAN`). Their structure is the country
 * code, two check digits, the five-digit institution identification (IID) and a
 * twelve-character account number (ISO 13616, CH and LI: `2!n5!n12!c`).
 */
final readonly class Iban
{
    /** The country codes a QR-bill account may have (IG 2.3, 4.2.2, element IBAN). */
    private const array COUNTRY_CODES = ['CH', 'LI'];

    /** The fixed length of a CH or LI IBAN (IG 2.3, 4.2.2, element IBAN). */
    private const int LENGTH = 21;

    /**
     * The institution identification range reserved for QR-IBANs (FR-MDM FR-9b:
     * QR-IID 30000-31999).
     */
    private const int QR_IID_MIN = 30000;

    private const int QR_IID_MAX = 31999;

    private function __construct(
        /** Normalised: no whitespace, upper case. */
        private string $iban,
    ) {
    }

    /**
     * The account from an IBAN as entered: whitespace is removed and letters are
     * upper-cased, so the printed form in groups of four is accepted too.
     *
     * @throws InvalidArgumentException if the value is not a valid CH or LI IBAN
     */
    public static function fromString(string $iban): self
    {
        $iban = self::normalize($iban);
        $error = self::error($iban);

        if (null !== $error) {
            throw new InvalidArgumentException($error);
        }

        return new self($iban);
    }

    /**
     * Whether the value is a valid CH or LI IBAN, as {@see fromString()} accepts it - for
     * form validation without catching an exception (FR-MDM FR-9a).
     */
    public static function isValid(string $iban): bool
    {
        return null === self::error(self::normalize($iban));
    }

    /**
     * The IBAN as encoded: without whitespace, upper case (IG 2.3, 4.2.2, element `IBAN`).
     */
    public function toString(): string
    {
        return $this->iban;
    }

    /**
     * The print form: in groups of four from the left (IG 2.3, 3.5.4), e.g.
     * `CH44 3199 9123 0008 8901 2`.
     */
    public function format(): string
    {
        return Format::blocks($this->iban, 4, false);
    }

    /**
     * Whether this is a QR-IBAN: its institution identification, positions 5 to 9, lies in
     * the QR-IID range 30000-31999 (FR-MDM FR-9b). Only a QR-IBAN carries a QR reference
     * (IG 2.3, 4.2.2, element `Tp`).
     */
    public function isQrIban(): bool
    {
        $iid = (int) substr($this->iban, 4, 5);

        return $iid >= self::QR_IID_MIN && $iid <= self::QR_IID_MAX;
    }

    /**
     * Whitespace removed and upper-cased. strtoupper() is locale-independent since PHP 8.2
     * and only maps a-z.
     */
    private static function normalize(string $iban): string
    {
        return strtoupper(preg_replace('/\s+/u', '', $iban) ?? $iban);
    }

    /**
     * Why a normalised value is not a valid account, or null if it is.
     */
    private static function error(string $iban): ?string
    {
        // fixed length 21 (IG 2.3, 4.2.2, element IBAN)
        if (self::LENGTH !== strlen($iban)) {
            return sprintf('IBAN must be %d characters long', self::LENGTH);
        }

        // only CH and LI (IG 2.3, 4.2.2, element IBAN)
        if (!in_array(substr($iban, 0, 2), self::COUNTRY_CODES, true)) {
            return 'IBAN must have the country code CH or LI';
        }

        // CH and LI: two check digits, a five-digit IID, a twelve-character account number
        // (ISO 13616, 2!n5!n12!c); the "D" modifier, because "$" alone also matches before a
        // trailing newline
        if (1 !== preg_match('/^[A-Z]{2}([0-9]{2})[0-9]{5}[0-9A-Z]{12}$/D', $iban, $match)) {
            return 'IBAN must have two check digits, a five-digit institution identification and 12 characters A-Z or 0-9';
        }

        // 98 - n for n in 0..96 gives only 02 to 98 (ISO 13616; ISO 7064 MOD 97-10); 00, 01
        // and 99 would otherwise pass as aliases of 97, 98 and 02
        $checkDigits = (int) $match[1];

        // the first four characters moved to the end leave 1 modulo 97 (ISO 13616;
        // ISO 7064 MOD 97-10; FR-MDM FR-9a)
        if ($checkDigits < 2 || $checkDigits > 98 || 1 !== Checksum::mod97(substr($iban, 4).substr($iban, 0, 4))) {
            return 'IBAN check digits are wrong';
        }

        return null;
    }
}
