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

use InvalidArgumentException;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Exception\SwissQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\CreditorReference;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * QrBill::create() in Mode::STRICT (E-QB4, QB.5 §1): a bill whose payload is valid by the
 * Implementation Guidelines, or InvalidQrBillException with every violation - the data is never
 * changed.
 */
final class StrictModeTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    private const string QRR = '210000000003139471430009017';

    /**
     * The same valid input yields the identical payload and print forms in both modes
     * (QB.5 §6) - for every reference type and with a debtor.
     */
    #[DataProvider('validInputProvider')]
    public function testLenientAndStrictAgreeOnValidInput(?int $amount, ?string $reference, ?string $subject): void
    {
        $lenient = $this->create(Mode::LENIENT, self::debtor(), $amount, $reference, $subject);
        $strict = $this->create(Mode::STRICT, self::debtor(), $amount, $reference, $subject);

        $this->assertSame(Mode::STRICT, $strict->mode);
        $this->assertSame($lenient->qrPayload(), $strict->qrPayload());
        $this->assertSame(
            [$lenient->iban, $lenient->ibanFormatted, $lenient->reference, $lenient->referenceFormatted, $lenient->referenceType, $lenient->subject, $lenient->amount, $lenient->amountPrinted],
            [$strict->iban, $strict->ibanFormatted, $strict->reference, $strict->referenceFormatted, $strict->referenceType, $strict->subject, $strict->amount, $strict->amountPrinted],
        );
    }

    /**
     * @return iterable<string, array{0: int|null, 1: string|null, 2: string|null}>
     */
    public static function validInputProvider(): iterable
    {
        yield 'QRR' => [199700, self::QRR, 'Order from 15.06.2026'];
        yield 'QRR grouped' => [199700, '21 00000 00003 13947 14300 09017', null];
        yield 'SCOR' => [100, 'RF18539007547034', ''];
        yield 'NON, open amount' => [null, null, null];
        yield 'message of exactly 140 characters' => [1, self::QRR, str_repeat('€', 140)];
        yield 'largest amount' => [Payload::MAX_AMOUNT, self::QRR, 'Ștefan'];
    }

    /**
     * The strict payload of the bundle's own structured test bill is the bundle's payload,
     * byte for byte (golden fixture of QB.2).
     */
    public function testTheStrictPayloadOfAValidBillIsTheGoldenOne(): void
    {
        $bill = $this->create(Mode::STRICT, Party::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach'), 199700, self::QRR, 'Order from 15.06.2026');

        $this->assertSame(file_get_contents(__DIR__.'/../fixtures/golden/s_full.txt'), $bill->qrPayload());
    }

    /**
     * Without a debtor, the strict payload leaves the ultimate debtor's group empty - an
     * unused optional group is not delivered (IG 2.3, 4.2.2, UltmtDbtr; 4.1.5). The
     * lenient mode keeps the bundle's "S" and "CH" there (golden s_open.txt).
     */
    public function testWithoutDebtorTheDebtorGroupIsEmpty(): void
    {
        $strict = explode("\n", $this->create(Mode::STRICT, new Party(''), null, null, null)->qrPayload());
        $lenient = explode("\n", $this->create(Mode::LENIENT, new Party(''), null, null, null)->qrPayload());

        $this->assertCount(Payload::LINE_COUNT, $strict);
        $this->assertSame(array_fill(0, 7, ''), array_slice($strict, 20, 7));
        $this->assertSame(['S', '', '', '', '', '', 'CH'], array_slice($lenient, 20, 7));

        // every other line is the same
        $this->assertSame(array_slice($lenient, 0, 20), array_slice($strict, 0, 20));
        $this->assertSame(array_slice($lenient, 27), array_slice($strict, 27));
    }

    /**
     * Strict changes nothing: a message is neither trimmed nor cut, a party is taken as
     * given. Only the IBAN and the reference are brought into their encoded form.
     */
    public function testStrictKeepsTheData(): void
    {
        $bill = QrBill::create(AddressType::STRUCTURED, self::creditor(), self::debtor(), 'ch44 3199 9123 0008 8901 2', self::IBAN, 100, '21 00000 00003 13947 14300 09017', ' Order ', Mode::STRICT);

        $this->assertSame(' Order ', $bill->subject);
        $this->assertSame(self::QR_IBAN, $bill->iban);
        $this->assertSame(self::QRR, $bill->reference);
        $this->assertEquals(self::debtor(), $bill->sender);
        $this->assertContains(' Order ', explode("\n", $bill->qrPayload()));

        // lenient cuts what strict rejects
        $this->assertSame(140, mb_strlen($this->create(Mode::LENIENT, self::debtor(), 100, self::QRR, str_repeat('x', 141))->subject));
        $this->assertSame([['message', Violation::TOO_LONG]], $this->rejected(self::debtor(), 100, self::QRR, str_repeat('x', 141)));
    }

    /**
     * A Creditor Reference is encoded and printed in upper case, however its letters were
     * entered. ISO 11649 defines the prefix "RF" and compares the letters regardless of
     * case, as CreditorReference::isValid() does; like the IBAN, the reference is brought
     * into the form in which it is encoded (IG 2.3, 4.2.2, IBAN and Ref) - it used to be
     * written as entered, "rf18…" included. Swept over every combination of upper and
     * lower case of a reference with eight letters, grouped as printed.
     *
     * The lenient mode keeps the reference as given, as tcpdf2-bundle 8.5.1 did.
     */
    public function testACreditorReferenceIsEncodedInUpperCase(): void
    {
        $reference = CreditorReference::generate('ABCXYZ12');
        $letters = array_keys(array_filter(str_split($reference), ctype_alpha(...)));
        $checked = 0;

        for ($mask = 0; $mask < 2 ** \count($letters); ++$mask) {
            $entered = $reference;
            foreach ($letters as $bit => $position) {
                if (0 !== ($mask & (1 << $bit))) {
                    $entered[$position] = strtolower($entered[$position]);
                }
            }

            $entered = implode(' ', str_split($entered, 4));
            $bill = QrBill::create(AddressType::STRUCTURED, self::creditor(), new Party(''), self::QR_IBAN, self::IBAN, 100, $entered, null, Mode::STRICT);

            $this->assertSame($reference, $bill->reference, $entered);
            $this->assertSame(CreditorReference::format($reference), $bill->referenceFormatted, $entered);
            $this->assertSame($reference, explode("\n", $bill->qrPayload())[28], $entered);
            ++$checked;
        }

        $this->assertSame(256, $checked);

        $lenient = $this->create(Mode::LENIENT, new Party(''), 100, strtolower($reference), null);
        $this->assertSame(strtolower($reference), $lenient->reference);
    }

    /**
     * A reference that is not valid UTF-8 is rejected, never dropped. It used to be
     * detected as NON, so the bill passed without its reference and on the plain IBAN
     * instead of the QR-IBAN (IG 2.3, 4.2.2, Ref; 4.1.1: UTF-8). Swept over every byte that
     * cannot stand alone in UTF-8 and over malformed sequences (overlong, surrogate,
     * truncated, beyond U+10FFFF), at the start, inside and at the end of a QR reference
     * and of a Creditor Reference.
     */
    public function testAReferenceThatIsNotUtf8IsRejected(): void
    {
        $sequences = [...array_map(\chr(...), range(0x80, 0xFF)), "\xC0\xAF", "\xED\xA0\x80", "\xE2\x82", "\xF4\x90\x80\x80"];
        $checked = 0;

        foreach ([self::QRR, 'RF18539007547034'] as $reference) {
            foreach ($sequences as $sequence) {
                foreach ([0, 4, \strlen($reference)] as $offset) {
                    $broken = substr_replace($reference, $sequence, $offset, 0);
                    $this->assertSame([['reference', Violation::REFERENCE]], $this->rejected(self::debtor(), 100, $broken, null), bin2hex($broken));
                    ++$checked;
                }
            }
        }

        $this->assertSame(2 * (128 + 4) * 3, $checked);
    }

    /**
     * The negative cases of QB.5 §6, each rejected with its code.
     */
    #[DataProvider('negativeProvider')]
    public function testNegativeCasesAreRejected(AddressType $addressType, Party $creditor, Party $debtor, string $iban, ?int $amount, ?string $reference, string $field, string $code): void
    {
        try {
            QrBill::create($addressType, $creditor, $debtor, self::QR_IBAN, $iban, $amount, $reference, null, Mode::STRICT);
            $this->fail('InvalidQrBillException expected');
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertSame([[$field, $code]], array_map(static fn (Violation $violation): array => [$violation->field, $violation->code], $invalidQrBillException->violations));
        }
    }

    /**
     * @return iterable<string, array{0: AddressType, 1: Party, 2: Party, 3: string, 4: int|null, 5: string|null, 6: string, 7: string}>
     */
    public static function negativeProvider(): iterable
    {
        $creditor = self::creditor();
        $debtor = self::debtor();

        yield 'K in strict' => [AddressType::COMBINED, $creditor, $debtor, self::IBAN, 100, self::QRR, 'address_type', Violation::ADDRESS_TYPE];
        yield '0 amount in strict' => [AddressType::STRUCTURED, $creditor, $debtor, self::IBAN, 0, self::QRR, 'amount', Violation::AMOUNT];
        yield 'debtor with name but without city' => [AddressType::STRUCTURED, $creditor, Party::structured('Pia Rutschmann', null, null, '9400'), self::IBAN, 100, self::QRR, 'debtor.city', Violation::REQUIRED];
        yield 'XX country' => [AddressType::STRUCTURED, new Party(name: 'Robert Schneider AG', postalCode: '2501', city: 'Biel', countryCode: 'XX'), $debtor, self::IBAN, 100, self::QRR, 'creditor.country', Violation::COUNTRY];
        yield 'Cyrillic name' => [AddressType::STRUCTURED, $creditor, Party::structured('Пиа Рутшман', null, null, '9400', 'Rorschach'), self::IBAN, 100, self::QRR, 'debtor.name', Violation::CHARSET];
        yield 'SCOR on QR-IBAN' => [AddressType::STRUCTURED, $creditor, $debtor, self::QR_IBAN, 100, 'RF18539007547034', 'account', Violation::ACCOUNT];
    }

    /**
     * The exception carries exactly what Validator::bill() returns, and is catchable as
     * the base interface and the SPL InvalidArgumentException.
     */
    public function testTheExceptionCarriesTheFullList(): void
    {
        $arguments = [AddressType::COMBINED, new Party(name: '', countryCode: 'XX'), new Party(''), self::QR_IBAN, self::QR_IBAN, 0, 'RF18539007547034', "a\nb"];

        try {
            QrBill::create(...[...$arguments, Mode::STRICT]);
            $this->fail('InvalidQrBillException expected');
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertEquals(Validator::bill(...$arguments), $invalidQrBillException->violations);
            $this->assertCount(8, $invalidQrBillException->violations);
            $this->assertInstanceOf(SwissQrBillException::class, $invalidQrBillException);
            $this->assertInstanceOf(InvalidArgumentException::class, $invalidQrBillException);
            $this->assertStringStartsWith('The QR-bill breaks 8 rule(s): address_type [address_type]', $invalidQrBillException->getMessage());
        }
    }

    /**
     * Range and currency errors are collected in strict mode, not thrown on their own as
     * in lenient mode.
     */
    public function testAmountAndCurrencyAreCollected(): void
    {
        try {
            QrBill::create(AddressType::STRUCTURED, self::creditor(), self::debtor(), self::QR_IBAN, self::IBAN, -1, self::QRR, null, Mode::STRICT, 'USD');
            $this->fail('InvalidQrBillException expected');
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertSame(['amount', 'currency'], array_map(static fn (Violation $violation): string => $violation->code, $invalidQrBillException->violations));
        }
    }

    /**
     * A bill in EUR (IG 2.3, 4.2.2, `Ccy`): the strict and the lenient payload carry
     * "EUR" and are identical; a QR reference in EUR is rejected (IG 2.4, 2.12.1).
     */
    public function testABillInEur(): void
    {
        $lenient = QrBill::create(AddressType::STRUCTURED, self::creditor(), self::debtor(), self::QR_IBAN, self::IBAN, 199700, 'RF18539007547034', null, Mode::LENIENT, 'EUR');
        $strict = QrBill::create(AddressType::STRUCTURED, self::creditor(), self::debtor(), self::QR_IBAN, self::IBAN, 199700, 'RF18539007547034', null, Mode::STRICT, 'EUR');

        $this->assertSame('EUR', $strict->currency);
        $this->assertSame('EUR', explode("\n", $strict->qrPayload())[19]);
        $this->assertSame($lenient->qrPayload(), $strict->qrPayload());

        try {
            QrBill::create(AddressType::STRUCTURED, self::creditor(), self::debtor(), self::QR_IBAN, self::IBAN, 199700, self::QRR, null, Mode::STRICT, 'EUR');
            $this->fail('InvalidQrBillException expected');
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertSame(['reference'], array_map(static fn (Violation $violation): string => $violation->code, $invalidQrBillException->violations));
        }
    }

    private function create(Mode $mode, Party $debtor, ?int $amount, ?string $reference, ?string $subject): QrBill
    {
        return QrBill::create(AddressType::STRUCTURED, self::creditor(), $debtor, self::QR_IBAN, self::IBAN, $amount, $reference, $subject, $mode);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function rejected(Party $debtor, ?int $amount, ?string $reference, ?string $subject): array
    {
        try {
            $this->create(Mode::STRICT, $debtor, $amount, $reference, $subject);
        } catch (InvalidQrBillException $invalidQrBillException) {
            return array_map(static fn (Violation $violation): array => [$violation->field, $violation->code], $invalidQrBillException->violations);
        }

        return [];
    }

    private static function creditor(): Party
    {
        return Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');
    }

    private static function debtor(): Party
    {
        return Party::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach');
    }
}
