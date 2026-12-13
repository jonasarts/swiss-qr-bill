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

namespace jonasarts\SwissQrBill\Validation;

/**
 * A text field of a QR-bill that is checked on its own, at data entry (OQ-QB1:
 * FR-CON BR-2a, FR-MDM FR-9j) - see {@see Validator::field()}.
 *
 * The value is the field name a {@see Violation} reports.
 */
enum Field: string
{
    /** Name or company (IG 2.3, 4.2.2, `Name`). */
    case NAME = 'name';

    /** Street or P.O. box (IG 2.3, 4.2.2, `StrtNmOrAdrLine1`, type S). */
    case STREET = 'street';

    /** Building number (IG 2.3, 4.2.2, `BldgNbOrAdrLine2`, type S; optional, FR-MDM D17). */
    case BUILDING_NUMBER = 'building_number';

    /** Postal code, without a country prefix (IG 2.3, 4.2.2, `PstCd`). */
    case POSTAL_CODE = 'postal_code';

    /** Town (IG 2.3, 4.2.2, `TwnNm`). */
    case CITY = 'city';

    /** Country code, ISO 3166-1 alpha-2 (IG 2.3, 4.2.2, `Ctry`). */
    case COUNTRY = 'country';

    /** Unstructured message - "additional information" (IG 2.3, 4.2.2, `Ustrd`). */
    case MESSAGE = 'message';

    /**
     * The maximum length in characters, not bytes (IG 2.3, 4.2.2: `Name` and
     * `StrtNmOrAdrLine1` "Maximum 70 characters", `BldgNbOrAdrLine2` "max. 16",
     * `PstCd` "Maximum 16", `TwnNm` "Maximum 35", `Ustrd` "Maximum 140"). Null for the
     * country, which is checked against the list of codes instead.
     *
     * The message shares its 140 characters with the billing information (4.2.2,
     * `AddInf`); this library never writes billing information, so the message has all
     * of them.
     */
    public function maxLength(): ?int
    {
        return match ($this) {
            self::NAME, self::STREET => 70,
            self::BUILDING_NUMBER, self::POSTAL_CODE => 16,
            self::CITY => 35,
            self::MESSAGE => 140,
            self::COUNTRY => null,
        };
    }

    /**
     * Whether a party must fill the field.
     *
     * IG 2.3, 4.2.2: `Name` and `Ctry` of the creditor are "M", `PstCd` and `TwnNm` "D"
     * within the mandatory creditor group; 4.3.1: "'Postal code', 'Town' and 'Country'
     * must be filled in." For the ultimate debtor, an optional group, the same four are
     * "D": required once the debtor is given (4.1.5). Street and building number are "O"
     * (FR-MDM D17), the message is "O".
     */
    public function isRequired(): bool
    {
        return match ($this) {
            self::NAME, self::POSTAL_CODE, self::CITY, self::COUNTRY => true,
            self::STREET, self::BUILDING_NUMBER, self::MESSAGE => false,
        };
    }
}
