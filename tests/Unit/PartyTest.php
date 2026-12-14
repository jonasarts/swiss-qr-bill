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
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use PHPUnit\Framework\TestCase;

/**
 * Normalisation of one QR-bill party: field limits, name trimming and the per-type
 * address lines.
 *
 * Moved from tcpdf2-bundle 8.5.1 (EsrPartyTest), plus the factories that replace the
 * bundle's Address::structured() / Address::combined().
 */
final class PartyTest extends TestCase
{
    public function testNameIsTrimmedForEitherParty(): void
    {
        $party = Party::truncated("  Robert Schneider AG \n", null, null, null, null, null, null, 'CH');

        $this->assertSame('Robert Schneider AG', $party->name);
    }

    public function testWhitespaceOnlyNameCountsAsAbsent(): void
    {
        $party = Party::truncated('   ', null, null, null, null, null, null, 'CH');

        $this->assertSame('', $party->name);
        $this->assertFalse($party->hasName());
    }

    public function testNullAddressFieldsBecomeEmptyStrings(): void
    {
        $party = Party::truncated('Name', null, null, null, null, null, null, 'CH');

        $this->assertSame('', $party->addressLine1);
        $this->assertSame('', $party->street);
        $this->assertSame('', $party->city);
    }

    /**
     * A value that would exceed its field is cut to exactly the permitted length,
     * ellipsis included.
     *
     * Implementation Guidelines 2.3, chapter 4.2.2: Name and Street "maximum 70
     * characters permitted", Building number and Postal code "max. 16", Town "maximum
     * 35". The ellipsis is Basic Latin and therefore within the permitted character set
     * (4.1.1).
     */
    public function testOverlongFieldsAreCutToThePermittedLength(): void
    {
        $party = Party::truncated(
            str_repeat('a', 100),
            null,
            str_repeat('s', 100),
            null,
            str_repeat('b', 40),
            null,
            str_repeat('c', 60),
            'CH',
        );

        $this->assertSame(str_repeat('a', 67).'...', $party->name);
        $this->assertSame(str_repeat('b', 13).'...', $party->buildingNumber);
        $this->assertSame(str_repeat('c', 32).'...', $party->city);

        $this->assertSame(70, mb_strlen($party->name));
        $this->assertSame(70, mb_strlen($party->addressLine2));
        $this->assertSame(16, mb_strlen($party->buildingNumber));
        $this->assertSame(35, mb_strlen($party->city));
    }

    /**
     * A value that already fits is left exactly as it is.
     */
    public function testFieldsAtTheLimitAreNotTouched(): void
    {
        $exactly70 = str_repeat('a', 70);
        $party = Party::truncated($exactly70, null, null, null, null, null, null, 'CH');

        $this->assertSame($exactly70, $party->name);
    }

    /**
     * Every field, swept over lengths 0 to its limit + 2 with characters of one, two and
     * three bytes: up to the limit the value is kept, beyond it the value is cut to the
     * limit, ending in "...". The limits are written out from IG 2.3, 4.2.2: Name, Street
     * and the free-form address lines 70, Building number and Postal code 16, Town 35.
     */
    public function testEveryFieldIsCutAtItsOwnLimit(): void
    {
        $limits = ['name' => 70, 'addressLine1' => 70, 'addressLine2' => 70, 'street' => 70, 'buildingNumber' => 16, 'postalCode' => 16, 'city' => 35];

        foreach ($limits as $field => $limit) {
            foreach (['a', 'ä', '€'] as $character) {
                for ($length = 0; $length <= $limit + 2; ++$length) {
                    $value = str_repeat($character, $length);
                    $fields = [...array_fill_keys(array_keys($limits), null), 'name' => 'Name', $field => $value];
                    $party = Party::truncated($fields['name'], $fields['addressLine1'], $fields['addressLine2'], $fields['street'], $fields['buildingNumber'], $fields['postalCode'], $fields['city'], 'CH');

                    $expected = $length <= $limit ? $value : str_repeat($character, $limit - 3).'...';
                    $this->assertSame($expected, $party->{$field}, sprintf('%s, %d × %s', $field, $length, $character));
                }
            }
        }
    }

    public function testStructuredModeUsesTheStructuredFields(): void
    {
        $party = Party::truncated('Name', 'ignored 1', 'ignored 2', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');

        $this->assertSame(
            ['Name', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'],
            $party->payloadLines(AddressType::STRUCTURED),
        );
    }

    /**
     * Type K writes the two free-form lines and leaves the postal/city positions empty -
     * the positions still have to be present.
     */
    public function testCombinedModeLeavesThePostalPositionsEmpty(): void
    {
        $party = Party::truncated('Name', 'Rue du Lac 1268', '2501 Biel', 'ignored', 'ignored', 'ignored', 'ignored', 'CH');

        $this->assertSame(
            ['Name', 'Rue du Lac 1268', '2501 Biel', '', '', 'CH'],
            $party->payloadLines(AddressType::COMBINED),
        );
    }

    /**
     * The address lines printed below the name: type S always yields two lines, street
     * and building number, then postal code and town, each trimmed where a part is
     * missing; type K yields its free-form lines, leaving out an empty one. The asymmetry
     * is the printed output of tcpdf2-bundle, kept deliberately (E-QB4) - a change would
     * move text on every bill.
     */
    public function testTheDisplayLinesOfEitherAddressType(): void
    {
        $cases = [
            'S, complete' => [new Party('Name', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel'), AddressType::STRUCTURED, ['Rue du Lac 1268', '2501 Biel']],
            'S, no building number' => [new Party('Name', street: 'Rue du Lac', postalCode: '2501', city: 'Biel'), AddressType::STRUCTURED, ['Rue du Lac', '2501 Biel']],
            'S, building number only' => [new Party('Name', buildingNumber: '1268', city: 'Biel'), AddressType::STRUCTURED, ['1268', 'Biel']],
            'S, no address' => [new Party('Name'), AddressType::STRUCTURED, ['', '']],
            'K, both lines' => [new Party('Name', 'Rue du Lac 1268', '2501 Biel'), AddressType::COMBINED, ['Rue du Lac 1268', '2501 Biel']],
            'K, second line only' => [new Party('Name', addressLine2: '2501 Biel'), AddressType::COMBINED, ['2501 Biel']],
            'K, no address' => [new Party('Name'), AddressType::COMBINED, []],
        ];

        foreach ($cases as $label => [$party, $type, $lines]) {
            $this->assertSame($lines, $party->displayLines($type), $label);
        }
    }

    public function testPayloadAlwaysYieldsSixLines(): void
    {
        $empty = Party::truncated('', null, null, null, null, null, null, 'CH');

        $this->assertCount(6, $empty->payloadLines(AddressType::STRUCTURED));
        $this->assertCount(6, $empty->payloadLines(AddressType::COMBINED));
    }

    /**
     * The structured factory fills the structured fields only and takes the values as
     * given; the country code is checked and upper-cased.
     */
    public function testStructuredFactory(): void
    {
        $party = Party::structured('Name', 'Rue du Lac', '1268', '2501', 'Biel', 'ch');

        $this->assertEquals(
            new Party(name: 'Name', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
            $party,
        );
        $this->assertEquals(new Party(name: 'Name'), Party::structured('Name'));
    }

    /**
     * The combined factory fills the two free-form lines only and takes the values as
     * given; the country code is checked and upper-cased.
     */
    public function testCombinedFactory(): void
    {
        $party = Party::combined('Name', 'Rue du Lac 1268', '2501 Biel', 'ch');

        $this->assertEquals(
            new Party(name: 'Name', addressLine1: 'Rue du Lac 1268', addressLine2: '2501 Biel', countryCode: 'CH'),
            $party,
        );
        $this->assertEquals(new Party(name: 'Name'), Party::combined('Name'));
    }

    /**
     * Both factories reject a country code that is not two letters, with the message of
     * the bundle's Address DTO (see CountryCodeTest for the sweep).
     */
    public function testFactoriesRejectAnInvalidCountryCode(): void
    {
        foreach ([
            'structured' => static fn (): Party => Party::structured('Name', countryCode: 'CHE'),
            'combined' => static fn (): Party => Party::combined('Name', countryCode: 'C1'),
        ] as $factory => $call) {
            try {
                $call();
                $this->fail($factory.' accepted an invalid country code');
            } catch (InvalidArgumentException $e) {
                $this->assertStringEndsWith('is not ISO-3166 alpha-2', $e->getMessage(), $factory);
            }
        }
    }
}
