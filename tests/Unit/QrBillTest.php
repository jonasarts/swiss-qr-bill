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
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the bill prints, checked against what it encodes.
 *
 * Implementation Guidelines 2.3, 3.5.3 / 3.6.3: the printed amount uses a blank as the
 * thousands separator and a full stop as the decimal separator, with two decimals
 * ("CHF 1 590.00"). 3.5.4 / 3.6.2: the printed values are the ones in the Swiss QR Code.
 *
 * Moved from tcpdf2-bundle 8.5.1 (EsrBillTest); the mode and currency tests are new.
 */
final class QrBillTest extends TestCase
{
    /**
     * The guidelines' own examples.
     */
    public function testTheAmountIsPrintedAsTheGuidelinesShowIt(): void
    {
        $this->assertSame('1 590.00', $this->bill(159000)->amountPrinted);
        $this->assertSame('0.10', $this->bill(10)->amountPrinted);
        $this->assertSame('999 999 999.99', $this->bill(Payload::MAX_AMOUNT)->amountPrinted);
    }

    /**
     * Swept over every change in the number of digits, from one centime to the maximum:
     * the printed amount is grouped in threes from the decimal point, and without the
     * blanks it is exactly the amount the QR code carries.
     */
    public function testThePrintedAmountIsTheEncodedOneGroupedInThrees(): void
    {
        $amounts = [];
        for ($power = 1; $power <= 11; ++$power) {
            $amounts[] = 10 ** ($power - 1);
            $amounts[] = 10 ** $power - 1;
        }

        foreach ($amounts as $amount) {
            $bill = $this->bill($amount);
            $encoded = explode("\n", $bill->qrPayload())[18];

            $this->assertMatchesRegularExpression('/^\d{1,3}( \d{3})*\.\d{2}$/', $bill->amountPrinted, (string) $amount);
            $this->assertSame($encoded, str_replace(' ', '', $bill->amountPrinted), (string) $amount);
        }
    }

    /**
     * "0" is a value like any other. It used to be taken for "nothing" when printing - a
     * payer named "0" got the blank "Zahlbar durch (Name/Adresse)" field - while the QR
     * code carried it, so the printed bill did not match its code.
     *
     * The bundle checks the printed information blocks, which it renders; here the values
     * those blocks are built from are checked: the payer counts as named, and the line is
     * among the payer's name, address lines and the additional information.
     *
     * @param array<string, string> $payerFields
     */
    #[DataProvider('zeroValueProvider')]
    public function testAZeroIsPrintedAsItIsEncoded(AddressType $addressType, array $payerFields, string $subject, string $expectedLine): void
    {
        $bill = QrBill::create(
            $addressType,
            new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
            new Party(...['name' => 'Pia Rutschmann', 'countryCode' => 'CH', ...$payerFields]),
            'CH4431999123000889012',
            'CH5800791123000889012',
            199700,
            '210000000003139471430009017',
            $subject,
        );

        $this->assertContains($expectedLine, explode("\n", $bill->qrPayload()));

        $this->assertTrue($bill->sender->hasName());
        $this->assertContains($expectedLine, [
            $bill->sender->name,
            ...$bill->sender->displayLines($bill->addressType),
            ...($bill->hasSubject() ? [$bill->subject] : []),
        ]);
    }

    /**
     * @return iterable<string, array{0: AddressType, 1: array<string, string>, 2: string, 3: string}>
     */
    public static function zeroValueProvider(): iterable
    {
        yield 'payer named "0"' => [AddressType::STRUCTURED, ['name' => '0'], '', '0'];
        yield 'additional information "0"' => [AddressType::STRUCTURED, [], '0', '0'];
        yield 'address line "0" (type K)' => [AddressType::COMBINED, ['addressLine1' => '0'], '', '0'];
    }

    /**
     * What a renderer reads for the amount field: an open bill - no amount, or zero in the
     * lenient mode - has no amount to print and gets the corner-marked field instead
     * (Implementation Guidelines 2.3, 3.5.3), with "0.00" standing in for the printed
     * amount; one centime is printed. The same in both modes.
     */
    public function testAnOpenBillHasNoAmountToPrint(): void
    {
        $party = Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');
        $cases = [
            'lenient, null' => [Mode::LENIENT, null, false, '0.00'],
            'lenient, zero' => [Mode::LENIENT, 0, false, '0.00'],
            'lenient, one centime' => [Mode::LENIENT, 1, true, '0.01'],
            'strict, null' => [Mode::STRICT, null, false, '0.00'],
            'strict, one centime' => [Mode::STRICT, 1, true, '0.01'],
        ];

        foreach ($cases as $label => [$mode, $amount, $hasAmount, $printed]) {
            $bill = QrBill::create(AddressType::STRUCTURED, $party, new Party(''), 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017', '', $mode);

            $this->assertSame($hasAmount, $bill->hasAmount(), $label);
            $this->assertSame($printed, $bill->amountPrinted, $label);
        }
    }

    /**
     * The lenient mode is still the default (decision E-QB4: deprecated, removed in 3.0)
     * and is kept on the bill; the strict mode is the only other one (QB.5).
     */
    public function testTheModeDefaultsToLenient(): void
    {
        $this->assertSame(Mode::LENIENT, $this->bill(100)->mode);
        $this->assertSame([Mode::LENIENT, Mode::STRICT], Mode::cases());
    }

    /**
     * Lenient mode keeps the behaviour of tcpdf2-bundle 8.5.1 (E-QB4; QB.4 §4.4): the
     * account is picked by reference type and taken as given - neither the IBAN check nor
     * the account rule throws, even for an invalid IBAN or a plain IBAN with QRR. Strict
     * mode (QB.5) will report these.
     */
    public function testLenientModeDoesNotCheckTheAccount(): void
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');

        // QRR on a plain IBAN given as the QR-IBAN
        $bill = QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH9300762011623852957', 'CH9300762011623852958', 100, '210000000003139471430009017', '');
        $this->assertSame('CH9300762011623852957', $bill->iban);

        // SCOR on a QR-IBAN given as the IBAN, with a wrong check digit
        $bill = QrBill::create(AddressType::STRUCTURED, $party, $party, '', 'CH4431999123000889013', 100, 'RF18539007547034', '');
        $this->assertSame('CH4431999123000889013', $bill->iban);
        $this->assertStringContainsString("\nCH4431999123000889013\n", $bill->qrPayload());
    }

    /**
     * Exactly CHF and EUR are accepted (Implementation Guidelines 2.3, 4.2.2, element Ccy:
     * "Only CHF and EUR are permitted.") - by the bill and by the payload builder alike,
     * compared exactly, and encoded as given.
     *
     * Swept over every code of three ASCII letters, upper and lower case, and over CHF
     * and EUR with surrounding whitespace.
     */
    public function testOnlyChfAndEurAreAccepted(): void
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $entryPoints = [
            'QrBill::create()' => static fn (string $currency): string => QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', 100, '', '', currency: $currency)->qrPayload(),
            'Payload::build()' => static fn (string $currency): string => Payload::build(AddressType::STRUCTURED, 'CH5800791123000889012', $party, $party, 100, '', '', $currency),
        ];

        $codes = ['', 'CHF ', ' CHF', "CHF\n", 'CH', 'CHFF', 'EUR ', ' EUR', 'EU', 'EURO'];
        foreach (range('A', 'Z') as $a) {
            foreach (range('A', 'Z') as $b) {
                foreach (range('A', 'Z') as $c) {
                    $codes[] = $a.$b.$c;
                    $codes[] = strtolower($a.$b.$c);
                }
            }
        }

        foreach ($entryPoints as $name => $call) {
            $accepted = [];
            $wrongMessages = [];

            foreach ($codes as $code) {
                try {
                    $accepted[$code] = explode("\n", $call($code))[19];
                } catch (InvalidArgumentException $e) {
                    // the line feed of "CHF\n" is quoted escaped
                    if (sprintf('The QR-bill currency must be "CHF" or "EUR", got "%s".', str_replace("\n", '\u{000A}', $code)) !== $e->getMessage()) {
                        $wrongMessages[$code] = $e->getMessage();
                    }
                }
            }

            // accepted codes mapped to the currency line they produced
            $this->assertSame(['CHF' => 'CHF', 'EUR' => 'EUR'], $accepted, $name);
            $this->assertSame([], $wrongMessages, $name);
        }

        $this->assertSame('CHF', $this->bill(100)->currency);
    }

    private function bill(int $amount): QrBill
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');

        return QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017', '');
    }
}
