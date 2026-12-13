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

use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Validator::bill() and Validator::party(): every strict rule as a violation with a stable
 * code (QB.5 §4.2), all of them reported (no early exit).
 */
final class ValidatorTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    private const string QRR = '210000000003139471430009017';

    private const string SCOR = 'RF18539007547034';

    /**
     * Valid bills of every reference type report nothing - with and without a debtor,
     * with an open amount, with a creditor without building number (FR-MDM D17) and with
     * the largest amount.
     */
    #[DataProvider('validBillProvider')]
    public function testAValidBillReportsNothing(Party $debtor, ?int $amount, ?string $reference, ?string $subject, string $currency = 'CHF'): void
    {
        $this->assertSame([], Validator::bill(AddressType::STRUCTURED, $this->creditor(), $debtor, self::QR_IBAN, self::IBAN, $amount, $reference, $subject, $currency));
    }

    /**
     * @return iterable<string, array{0: Party, 1: int|null, 2: string|null, 3: string|null, 4?: string}>
     */
    public static function validBillProvider(): iterable
    {
        yield 'QRR, debtor' => [self::debtor(), 199700, self::QRR, 'Order from 15.06.2026'];
        yield 'QRR grouped as printed' => [self::debtor(), 199700, '21 00000 00003 13947 14300 09017', null];
        yield 'SCOR, debtor' => [self::debtor(), 1, self::SCOR, null];
        yield 'NON, no debtor, open amount' => [new Party(''), null, null, null];
        yield 'NON, empty reference' => [new Party(''), 100, '', ''];
        yield 'largest amount' => [self::debtor(), Payload::MAX_AMOUNT, self::QRR, null];
        yield 'debtor without street and building number (FR-MDM D17)' => [Party::structured('Pia Rutschmann', null, null, '9400', 'Rorschach'), 100, self::QRR, null];
        yield 'EUR with SCOR' => [self::debtor(), 100, self::SCOR, null, 'EUR'];
        yield 'EUR without reference' => [self::debtor(), 100, null, null, 'EUR'];
        yield 'Romanian and euro characters' => [Party::structured('Ștefan Țurcanu', 'Strada Mare', '1', '010011', 'București', 'RO'), 100, self::QRR, 'Preț 10 €'];
    }

    public function testACreditorWithoutBuildingNumberIsValid(): void
    {
        $this->assertSame([], Validator::party(Party::structured('Robert Schneider AG', 'Rue du Lac', null, '2501', 'Biel')));
    }

    /**
     * One case per violation code (QB.5 §6), each reported with its field and nothing
     * else.
     *
     * @param array{addressType?: AddressType, creditor?: Party, debtor?: Party, qrIban?: string, iban?: string, amount?: int|null, reference?: string|null, subject?: string|null, currency?: string} $arguments
     */
    #[DataProvider('violationProvider')]
    public function testEachRuleReportsItsCode(array $arguments, string $field, string $code): void
    {
        $violations = $this->validate($arguments);

        $this->assertSame([[$field, $code]], $this->pairs($violations));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function violationProvider(): iterable
    {
        yield 'charset: Cyrillic creditor name' => [['creditor' => Party::structured('Иван Петров', 'Rue du Lac', '1268', '2501', 'Biel')], 'creditor.name', Violation::CHARSET];
        yield 'line_break: LF in the debtor street' => [['debtor' => Party::structured('Pia Rutschmann', "Grosse\nMarktgasse", '28', '9400', 'Rorschach')], 'debtor.street', Violation::LINE_BREAK];
        yield 'line_break: TAB in the message' => [['subject' => "Order\t15"], 'message', Violation::LINE_BREAK];
        yield 'too_long: message of 141 characters' => [['subject' => str_repeat('ä', 141)], 'message', Violation::TOO_LONG];
        yield 'too_long: building number of 17 characters' => [['creditor' => Party::structured('Robert Schneider AG', 'Rue du Lac', str_repeat('1', 17), '2501', 'Biel')], 'creditor.building_number', Violation::TOO_LONG];
        yield 'required: creditor without postal code' => [['creditor' => Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', null, 'Biel')], 'creditor.postal_code', Violation::REQUIRED];
        yield 'required: debtor with name but without city' => [['debtor' => Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400')], 'debtor.city', Violation::REQUIRED];
        yield 'required: debtor with address but without name' => [['debtor' => Party::structured('', 'Grosse Marktgasse', '28', '9400', 'Rorschach')], 'debtor.name', Violation::REQUIRED];
        yield 'address_type: K' => [['addressType' => AddressType::COMBINED], 'address_type', Violation::ADDRESS_TYPE];
        yield 'country: XX' => [['creditor' => new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'XX')], 'creditor.country', Violation::COUNTRY];
        yield 'country: lower case' => [['debtor' => new Party(name: 'Pia Rutschmann', postalCode: '9400', city: 'Rorschach', countryCode: 'ch')], 'debtor.country', Violation::COUNTRY];
        yield 'amount: 0' => [['amount' => 0], 'amount', Violation::AMOUNT];
        yield 'amount: negative' => [['amount' => -1], 'amount', Violation::AMOUNT];
        yield 'amount: above 999 999 999.99' => [['amount' => Payload::MAX_AMOUNT + 1], 'amount', Violation::AMOUNT];
        yield 'currency: USD' => [['currency' => 'USD'], 'currency', Violation::CURRENCY];
        yield 'reference: QRR in EUR (IG 2.4, 2.12.1)' => [['currency' => 'EUR'], 'reference', Violation::REFERENCE];
        yield 'reference: QRR with a wrong check digit' => [['reference' => '210000000003139471430009018'], 'reference', Violation::REFERENCE];
        yield 'reference: QRR of zeros only' => [['reference' => str_repeat('0', 27)], 'reference', Violation::REFERENCE];
        yield 'reference: SCOR with wrong check digits' => [['reference' => 'RF19539007547034', 'qrIban' => '', 'iban' => self::IBAN], 'reference', Violation::REFERENCE];
        yield 'reference: NON with a value' => [['reference' => '0', 'iban' => self::IBAN], 'reference', Violation::REFERENCE];
        yield 'account: invalid IBAN' => [['reference' => null, 'iban' => 'CH5800791123000889013'], 'account', Violation::ACCOUNT];
        yield 'account: SCOR on a QR-IBAN' => [['reference' => self::SCOR, 'iban' => self::QR_IBAN], 'account', Violation::ACCOUNT];
        yield 'account: QRR on a plain IBAN' => [['qrIban' => self::IBAN], 'account', Violation::ACCOUNT];
    }

    /**
     * A bill with three faults reports all three, in the order of the checks (QB.5 §6:
     * no early exit).
     */
    public function testEveryFaultIsReported(): void
    {
        $violations = $this->validate([
            'creditor' => Party::structured('Иван Петров', 'Rue du Lac', '1268', '2501', 'Biel'),
            'amount' => 0,
            'iban' => self::QR_IBAN,
            'reference' => self::SCOR,
        ]);

        $this->assertSame(
            [['creditor.name', Violation::CHARSET], ['amount', Violation::AMOUNT], ['account', Violation::ACCOUNT]],
            $this->pairs($violations),
        );
    }

    /**
     * Everything at once: each check contributes, nothing stops the others.
     */
    public function testAllChecksRunToTheEnd(): void
    {
        $violations = $this->validate([
            'addressType' => AddressType::COMBINED,
            'creditor' => new Party(name: '', countryCode: 'XX'),
            'debtor' => new Party(name: "Pia\nRutschmann", countryCode: 'CH'),
            'qrIban' => 'CH00',
            'amount' => -5,
            'reference' => '1',
            'subject' => str_repeat('x', 141),
            'currency' => 'USD',
        ]);

        $this->assertSame([
            ['address_type', Violation::ADDRESS_TYPE],
            ['creditor.name', Violation::REQUIRED],
            ['creditor.postal_code', Violation::REQUIRED],
            ['creditor.city', Violation::REQUIRED],
            ['creditor.country', Violation::COUNTRY],
            ['debtor.name', Violation::LINE_BREAK],
            ['debtor.postal_code', Violation::REQUIRED],
            ['debtor.city', Violation::REQUIRED],
            ['amount', Violation::AMOUNT],
            ['currency', Violation::CURRENCY],
            ['reference', Violation::REFERENCE],
            ['account', Violation::ACCOUNT],
            ['message', Violation::TOO_LONG],
        ], $this->pairs($violations));
    }

    /**
     * An empty debtor is no debtor and is not checked; any value makes it a debtor whose
     * name, postal code and town are required (IG 2.3, 4.2.2, UltmtDbtr; 4.1.5) - also a
     * free-form line of type K, which the strict mode would otherwise drop.
     */
    public function testOnlyAGivenDebtorIsChecked(): void
    {
        $this->assertSame([], $this->validate(['debtor' => new Party('', countryCode: 'XX')]));

        foreach (['name', 'addressLine1', 'addressLine2', 'street', 'buildingNumber', 'postalCode', 'city'] as $property) {
            $debtor = new Party(...['name' => '', $property => 'x']);
            $fields = array_column($this->pairs($this->validate(['debtor' => $debtor])), 0);

            $this->assertNotSame([], $fields, $property);
            foreach ($fields as $field) {
                $this->assertStringStartsWith('debtor.', $field, $property);
            }
        }
    }

    /**
     * The amount range swept at its edges (IG 2.3, 4.2.2, `Amt`: 0.01 to 999 999 999.99;
     * empty for an open amount).
     */
    public function testTheAmountRange(): void
    {
        $cases = [
            [null, true], [1, true], [100, true], [Payload::MAX_AMOUNT - 1, true], [Payload::MAX_AMOUNT, true],
            [0, false], [-1, false], [Payload::MAX_AMOUNT + 1, false], [\PHP_INT_MIN, false], [\PHP_INT_MAX, false],
        ];

        foreach ($cases as [$amount, $valid]) {
            $this->assertSame($valid ? [] : [['amount', Violation::AMOUNT]], $this->pairs($this->validate(['amount' => $amount])), var_export($amount, true));
        }
    }

    /**
     * Only "CHF" and "EUR", compared exactly (IG 2.3, 4.2.2, `Ccy`) - swept over every
     * three-letter code in both cases. The bill uses a Creditor Reference, which both
     * currencies allow.
     */
    public function testOnlyChfAndEurPass(): void
    {
        foreach (range('A', 'Z') as $a) {
            foreach (range('A', 'Z') as $b) {
                foreach (range('A', 'Z') as $c) {
                    foreach ([$a.$b.$c, strtolower($a.$b.$c)] as $currency) {
                        $expected = in_array($currency, ['CHF', 'EUR'], true) ? [] : [['currency', Violation::CURRENCY]];
                        $this->assertSame($expected, $this->pairs($this->validate(['currency' => $currency, 'reference' => self::SCOR, 'qrIban' => '', 'iban' => self::IBAN])), $currency);
                    }
                }
            }
        }
    }

    /**
     * A QR reference only for CHF (IG 2.4, 2.10, 2.12.1, 4.2.2 `Ref`): swept over both
     * currencies and every reference type - QRR in EUR is the one combination rejected,
     * as "reference"; SCOR and NON go with both.
     */
    public function testTheQrReferenceIsForChfOnly(): void
    {
        foreach (['CHF', 'EUR'] as $currency) {
            foreach ([self::QRR, self::SCOR, null] as $reference) {
                $expected = 'EUR' === $currency && self::QRR === $reference ? [['reference', Violation::REFERENCE]] : [];
                $this->assertSame($expected, $this->pairs($this->validate(['currency' => $currency, 'reference' => $reference])), $currency.' '.var_export($reference, true));
            }
        }

        // an invalid QR reference in EUR is reported once, as invalid
        $violations = $this->validate(['currency' => 'EUR', 'reference' => '210000000003139471430009018']);
        $this->assertCount(1, $violations);
        $this->assertStringContainsString('not a valid QR reference', $violations[0]->detail);
    }

    /**
     * The position of a party field survives the "creditor."/"debtor." prefix.
     */
    public function testThePositionIsKeptForPartyFields(): void
    {
        $violations = $this->validate(['debtor' => Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Ro€schach Ж')]);

        $this->assertSame('debtor.city', $violations[0]->field);
        $this->assertSame(11, $violations[0]->position);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return list<Violation>
     */
    private function validate(array $arguments): array
    {
        $defaults = [
            'addressType' => AddressType::STRUCTURED,
            'creditor' => $this->creditor(),
            'debtor' => self::debtor(),
            'qrIban' => self::QR_IBAN,
            'iban' => self::IBAN,
            'amount' => 199700,
            'reference' => self::QRR,
            'subject' => 'Order from 15.06.2026',
            'currency' => 'CHF',
        ];

        /** @var array{addressType: AddressType, creditor: Party, debtor: Party, qrIban: string, iban: string, amount: int|null, reference: string|null, subject: string|null, currency: string} $arguments */
        $arguments = [...$defaults, ...$arguments];

        return Validator::bill(...$arguments);
    }

    /**
     * @param list<Violation> $violations
     *
     * @return list<array{0: string, 1: string}>
     */
    private function pairs(array $violations): array
    {
        return array_map(static fn (Violation $violation): array => [$violation->field, $violation->code], $violations);
    }

    private function creditor(): Party
    {
        return Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');
    }

    private static function debtor(): Party
    {
        return Party::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach');
    }
}
