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
use jonasarts\SwissQrBill\Format;
use jonasarts\SwissQrBill\Internal\Checksum;

/**
 * The Creditor Reference (SCOR) per ISO 11649: "RF", two check digits per ISO 7064
 * MOD 97-10 and 1 to 21 alphanumeric characters - at most 25 characters in all
 * (Implementation Guidelines 2.3, 4.2.2, element `Ref`; 2.12.2).
 */
final class CreditorReference
{
    /** The fixed start of every Creditor Reference (ISO 11649). */
    private const string PREFIX = 'RF';

    /** Shortest and longest payload after "RF" and the check digits (ISO 11649). */
    private const int PAYLOAD_MIN_LENGTH = 1;

    private const int PAYLOAD_MAX_LENGTH = 21;

    private function __construct()
    {
    }

    /**
     * Build a Creditor Reference from its payload.
     *
     * The payload is upper-cased; "RF00" is appended, the check digits are 98 minus the
     * remainder modulo 97, as two digits (ISO 11649; ISO 7064 MOD 97-10). Payload
     * `12026000042` gives `RF3712026000042` (FR-INV BR-15).
     *
     * @param string $payload 1 to 21 characters A-Z, a-z, 0-9
     *
     * @throws InvalidArgumentException if the payload is empty, longer than 21 characters or
     *                                  contains anything but letters A-Z and digits
     */
    public static function generate(string $payload): string
    {
        // strtoupper() is locale-independent since PHP 8.2 and only maps a-z
        $payload = strtoupper($payload);

        // 1 to 21 alphanumeric characters (ISO 11649; IG 2.3, 4.2.2, element Ref: up to 25 in all)
        if (1 !== preg_match('/^[0-9A-Z]{1,21}$/D', $payload)) {
            throw new InvalidArgumentException(sprintf('Creditor Reference payload must be %d to %d characters A-Z or 0-9', self::PAYLOAD_MIN_LENGTH, self::PAYLOAD_MAX_LENGTH));
        }

        // check digits 98 - (payload . "RF00") mod 97 (ISO 11649; ISO 7064 MOD 97-10)
        $checkDigits = 98 - Checksum::mod97($payload.self::PREFIX.'00');

        return sprintf('%s%02d%s', self::PREFIX, $checkDigits, $payload);
    }

    /**
     * Whether the reference is a valid Creditor Reference, ignoring whitespace and case
     * ({@see normalize()}): "RF", two check digits and 1 to 21 characters A-Z or 0-9 - 5 to
     * 25 characters (ISO 11649; IG 2.3, 4.2.2, element `Ref`) - whose rearranged form
     * (payload, then the first four characters) leaves the remainder 1 modulo 97
     * (ISO 7064 MOD 97-10).
     */
    public static function isValid(string $reference): bool
    {
        $reference = self::normalize($reference);

        // "RF", two check digits, 1 to 21 alphanumeric characters (ISO 11649)
        if (1 !== preg_match('/^RF([0-9]{2})[0-9A-Z]{1,21}$/D', $reference, $match)) {
            return false;
        }

        // 98 - n for n in 0..96 gives only 02 to 98 (ISO 7064 MOD 97-10); 00, 01 and 99
        // would otherwise pass as aliases of 97, 98 and 02
        $checkDigits = (int) $match[1];
        if ($checkDigits < 2 || $checkDigits > 98) {
            return false;
        }

        // the first four characters moved to the end leave 1 modulo 97 (ISO 7064 MOD 97-10)
        return 1 === Checksum::mod97(substr($reference, 4).substr($reference, 0, 4));
    }

    /**
     * The reference without any whitespace and upper-cased.
     *
     * A reference copied from a printed bill is grouped in blocks of four (IG 2.3, 3.5.4),
     * and ISO 11649 letters are compared regardless of case; the encoded reference has no
     * whitespace (IG 2.3, 4.2.2, element `Ref`).
     */
    public static function normalize(string $reference): string
    {
        return strtoupper(ReferenceType::normalize($reference));
    }

    /**
     * The print form: normalised and in groups of four from the left (IG 2.3, 3.5.4),
     * e.g. `RF37 1202 6000 042`. The reference is not validated.
     */
    public static function format(string $reference): string
    {
        return Format::blocks(self::normalize($reference), 4, false);
    }
}
