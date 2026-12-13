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

namespace jonasarts\SwissQrBill\Party;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Internal\Deprecation;

/**
 * One party of a QR-bill - the creditor or the debtor.
 *
 * Both address forms live on the same object: the free-form lines used by the combined
 * address type (K), and the structured street/building/postal/city used by the structured
 * type (S). Which of them is written is decided per address type by {@see payloadLines()},
 * so the callers do not branch on it themselves.
 *
 * The constructor takes values as-is. {@see structured()} and {@see combined()} build a
 * party of one address type and check its country code; {@see truncated()} applies the
 * field limits the lenient mode cuts to.
 */
final readonly class Party
{
    /**
     * Field limits from the Implementation Guidelines 2.3, 4.2.2: `Name` and
     * `StrtNmOrAdrLine1` "maximum 70 characters", `BldgNbOrAdrLine2` "maximum 16"
     * (type S) or 70 (type K, the second address line), `PstCd` "maximum 16", `TwnNm`
     * "maximum 35". A value that would exceed its limit is cut and marked with an
     * ellipsis, which is counted against the limit.
     */
    private const int MAX_NAME = 70;

    private const int MAX_ADDRESS_LINE = 70;

    private const int MAX_STREET = 70;

    private const int MAX_BUILDING_NUMBER = 16;

    private const int MAX_POSTAL_CODE = 16;

    private const int MAX_CITY = 35;

    /**
     * The trim marker. It is Basic Latin and therefore within the permitted character set
     * (Implementation Guidelines 2.3, 4.1.1).
     */
    private const string ELLIPSIS = '...';

    public function __construct(
        public string $name,
        public string $addressLine1 = '',
        public string $addressLine2 = '',
        public string $street = '',
        public string $buildingNumber = '',
        public string $postalCode = '',
        public string $city = '',
        public string $countryCode = 'CH',
    ) {
    }

    /**
     * A party with a structured address (type S): name, street, building number, postal
     * code and town (Implementation Guidelines 2.3, 4.2.2, `AdrTp` "S").
     *
     * The values are taken as-is; a missing one becomes the empty string. The country code
     * is checked and upper-cased by {@see CountryCode}.
     *
     * @throws InvalidArgumentException if the country code is not two letters
     */
    public static function structured(
        string $name,
        ?string $street = null,
        ?string $buildingNumber = null,
        ?string $postalCode = null,
        ?string $city = null,
        string $countryCode = 'CH',
    ): self {
        return new self(
            name: $name,
            street: $street ?? '',
            buildingNumber: $buildingNumber ?? '',
            postalCode: $postalCode ?? '',
            city: $city ?? '',
            countryCode: (new CountryCode($countryCode))->value,
        );
    }

    /**
     * A party with a combined address (type K): name and up to two free-form address
     * lines (Implementation Guidelines 2.3, 4.2.2, `AdrTp` "K").
     *
     * Deprecated with {@see AddressType::COMBINED}: the Implementation Guidelines 2.3, in
     * force since 21 November 2025, removed the combined address. Use {@see structured()}.
     *
     * The values are taken as-is; a missing one becomes the empty string. The country code
     * is checked and upper-cased by {@see CountryCode}.
     *
     * @deprecated since 1.0, removed in 3.0 — use Mode::STRICT with {@see structured()}.
     *             Every call raises a silenced E_USER_DEPRECATED.
     *
     * @throws InvalidArgumentException if the country code is not two letters
     */
    public static function combined(
        string $name,
        ?string $addressLine1 = null,
        ?string $addressLine2 = null,
        string $countryCode = 'CH',
    ): self {
        Deprecation::trigger(Deprecation::COMBINED_ADDRESS);

        return new self(
            name: $name,
            addressLine1: $addressLine1 ?? '',
            addressLine2: $addressLine2 ?? '',
            countryCode: (new CountryCode($countryCode))->value,
        );
    }

    /**
     * Build a party from raw input, cutting every field to its permitted length - the
     * lenient mode's handling of over-long values (decision E-QB4).
     *
     * The name is trimmed first. Surrounding whitespace would otherwise count against the
     * field limit and, for a debtor, make an effectively empty name read as present.
     *
     * The country code is taken as-is, as `tcpdf2-bundle` 8.5.1 did here; check it with
     * {@see CountryCode} first.
     *
     * Lenient mode only: the strict mode never cuts a value but reports it as `too_long`.
     *
     * @deprecated since 1.0, removed in 3.0 — use Mode::STRICT. Every call raises a
     *             silenced E_USER_DEPRECATED.
     */
    public static function truncated(
        string $name,
        ?string $addressLine1,
        ?string $addressLine2,
        ?string $street,
        ?string $buildingNumber,
        ?string $postalCode,
        ?string $city,
        string $countryCode,
    ): self {
        Deprecation::trigger(Deprecation::TRUNCATED_PARTY);

        return new self(
            self::clip(trim($name), self::MAX_NAME),
            self::clip($addressLine1 ?? '', self::MAX_ADDRESS_LINE),
            self::clip($addressLine2 ?? '', self::MAX_ADDRESS_LINE),
            self::clip($street ?? '', self::MAX_STREET),
            self::clip($buildingNumber ?? '', self::MAX_BUILDING_NUMBER),
            self::clip($postalCode ?? '', self::MAX_POSTAL_CODE),
            self::clip($city ?? '', self::MAX_CITY),
            $countryCode,
        );
    }

    /**
     * Whether the party carries no data at all: no name and no address line of either
     * address type. The country code is not counted, as the constructor defaults it to
     * "CH".
     *
     * An empty debtor is "no debtor": the ultimate debtor is an optional data group
     * (IG 2.3, 4.2.2, `UltmtDbtr`), so the strict mode checks only a debtor that is not
     * empty and writes the group of an empty one as empty lines (4.1.5).
     */
    public function isEmpty(): bool
    {
        foreach ([$this->name, $this->addressLine1, $this->addressLine2, $this->street, $this->buildingNumber, $this->postalCode, $this->city] as $value) {
            if ('' !== $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether this party is named at all. An unnamed debtor turns the amount and address
     * areas into corner-marked fields for the payer to fill in by hand.
     */
    public function hasName(): bool
    {
        // only an empty name is "no name": "0" is encoded, so it is printed too
        return '' !== $this->name;
    }

    /**
     * The six lines the SPC payload reserves for one party after its address type: the
     * name, four address lines whose meaning depends on the address type, and the country
     * code (Implementation Guidelines 2.3, 4.2.2, elements `Name`, `StrtNmOrAdrLine1`,
     * `BldgNbOrAdrLine2`, `PstCd`, `TwnNm`, `Ctry`; for type K, `PstCd` and `TwnNm` are
     * left empty).
     *
     * @return list<string>
     */
    public function payloadLines(AddressType $addressType): array
    {
        $address = match ($addressType) {
            AddressType::STRUCTURED => [$this->street, $this->buildingNumber, $this->postalCode, $this->city],
            AddressType::COMBINED => [$this->addressLine1, $this->addressLine2, '', ''],
        };

        return [$this->name, ...$address, $this->countryCode];
    }

    /**
     * The address lines printed below the name in the receipt and the payment part.
     *
     * Note the asymmetry between the address types, which the printed output of
     * `tcpdf2-bundle` has always had: type S emits both of its lines unconditionally, so
     * a party without a structured address produces two empty lines, while type K drops a
     * blank line. Changing this would move text on every bill, so it is preserved
     * deliberately (lenient mode, decision E-QB4).
     *
     * @return list<string>
     */
    public function displayLines(AddressType $addressType): array
    {
        if (AddressType::STRUCTURED === $addressType) {
            return [
                trim($this->street.' '.$this->buildingNumber),
                trim($this->postalCode.' '.$this->city),
            ];
        }

        return array_values(array_filter(
            [$this->addressLine1, $this->addressLine2],
            static fn (string $line): bool => '' !== $line,
        ));
    }

    /**
     * mb_strimwidth()'s width argument already covers the trim marker, so the limit is
     * passed through unchanged - the result is at most $limit characters including the
     * ellipsis, which is what "maximum N characters permitted" asks for.
     */
    private static function clip(string $value, int $limit): string
    {
        return mb_strimwidth($value, 0, $limit, self::ELLIPSIS, 'UTF-8');
    }
}
