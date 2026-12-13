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

namespace jonasarts\SwissQrBill\Tests\Unit\Differential;

use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\Reference\QrReference;
use jonasarts\SwissQrBill\Validation\Notice;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The payload of this library against an independent implementation,
 * sprain/swiss-qr-bill (require-dev only, used through its public API; no code taken
 * from it), over a matrix of bills (QB.6 §4.2).
 *
 * Each bill is built with both libraries - ours in Mode::STRICT - and the payloads are
 * compared after normalising the line separator only. Every expected difference is named
 * by its id in docs/06-differences-to-sprain.md, with the IG citation that justifies our
 * behaviour; a bill our strict mode rejects also records what sprain does with it
 * (rejects, keeps or changes the value). A sprain release that changes any of this turns
 * the test red - the cue to revisit the document.
 */
#[Group('differential')]
final class PayloadDifferentialTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    private const string QRR = '210000000003139471430009017';

    private const string SCOR = 'RF18539007547034';

    /**
     * The three status-A elements after the trailer EPD (`StrdBkgInf`, `AltPmt` twice),
     * which we write as empty lines and sprain omits - difference D1.
     */
    private const string TRAILING_ADDITIONAL_ELEMENTS = "\n\n\n";

    /**
     * The minimum size of the matrix of bills both libraries accept (QB.6 §4.2).
     */
    private const int MIN_ACCEPTED_BILLS = 40;

    private const string DIFFERENCES_DOCUMENT = __DIR__.'/../../../docs/06-differences-to-sprain.md';

    #[DataProvider('matrix')]
    public function testPayloadAgainstSprain(BillCase $case): void
    {
        $sprain = $case->sprain();
        $sprainPayload = $sprain->isValid() ? $this->lf($sprain->getQrCode()->getText()) : null;

        if ([] === $case->violations) {
            $ours = $this->withoutTrailingAdditionalElements($case->ours()->qrPayload());
        } else {
            $this->assertRejected($case);
            $ours = $this->withoutTrailingAdditionalElements($case->oursUnchecked());
        }

        switch ($case->sprain) {
            case BillCase::SPRAIN_SAME:
                $this->assertNotNull($sprainPayload, 'sprain rejects a bill it is expected to build');
                $this->assertSame($ours, $sprainPayload);
                break;
            case BillCase::SPRAIN_REJECTS:
                $this->assertNull($sprainPayload, 'sprain builds a bill it is expected to reject');
                break;
            case BillCase::SPRAIN_KEEPS:
                $this->assertNotNull($sprainPayload, 'sprain rejects a bill it is expected to build');
                $this->assertNotNull($case->probe);
                $this->assertHasLine($case->probe, $sprainPayload);
                break;
            case BillCase::SPRAIN_CHANGES:
                $this->assertNotNull($sprainPayload, 'sprain rejects a bill it is expected to build');
                $this->assertNotNull($case->probe);
                $this->assertNotNull($case->sprainWrites);
                $this->assertHasLine($case->oursWrites ?? $case->probe, $ours, 'our payload carries the value as given');
                $this->assertHasLine($case->sprainWrites, $sprainPayload);
                $this->assertStringNotContainsString("\n".$case->probe."\n", "\n".$sprainPayload."\n");
                break;
            default:
                $this->fail(sprintf('Unknown sprain outcome "%s".', $case->sprain));
        }
    }

    /**
     * The EUR bills of the matrix are identical in both libraries (above); our notices
     * about them are hints next to the payload, never violations (Validator::notices():
     * IG 2.4, 4.2.2 `UltmtDbtr`, `Ustrd`; 4.3.3; 5.1.4). sprain has no such hints.
     */
    public function testEurBillsCarryNoticesButKeepTheirPayload(): void
    {
        $bills = 0;
        foreach (self::acceptedInEur() as $label => [$case]) {
            $expected = [];
            if ($case->debtor instanceof Party) {
                $expected[] = 'debtor:'.Notice::EUR_DEBTOR_ADDRESS;
            }

            if (null !== $case->reference && '' !== $case->message) {
                $expected[] = 'message:'.Notice::EUR_MESSAGE_WITH_REFERENCE;
            }

            $notices = Validator::notices($case->debtor ?? new Party(''), $case->reference, $case->message, $case->currency);

            $this->assertSame($expected, array_map(static fn (Notice $notice): string => $notice->field.':'.$notice->code, $notices), $label);
            $this->assertSame('EUR', $case->ours()->currency, $label);
            ++$bills;
        }

        // SCOR and NON, with and without debtor, with and without message
        $this->assertSame(8, $bills);
    }

    /**
     * The matrix holds at least 40 bills both libraries accept (QB.6 §4.2), besides the
     * rejection cases.
     */
    public function testTheMatrixHoldsAtLeastFortyAcceptedBills(): void
    {
        $accepted = array_filter(
            iterator_to_array(self::matrix()),
            static fn (array $arguments): bool => [] === $arguments[0]->violations,
        );

        $this->assertGreaterThanOrEqual(self::MIN_ACCEPTED_BILLS, count($accepted));
    }

    /**
     * Address type K (D10): our strict mode rejects it (IG 2.3, 4.2.2, `AdrTp`; E-QB3);
     * sprain 5 cannot build it at all - its only address is the structured one.
     */
    public function testTheCombinedAddressTypeExistsInNeitherStrictMode(): void
    {
        $violations = Validator::bill(AddressType::COMBINED, self::creditor(), new Party(''), self::QR_IBAN, self::IBAN, 100, self::QRR, '');

        $this->assertSame(['address_type:'.Violation::ADDRESS_TYPE], $this->codes($violations));
        $this->assertFalse(class_exists('Sprain\\SwissQrBill\\DataGroup\\Element\\CombinedAddress'));
    }

    /**
     * Every difference the matrix names is described in docs/06-differences-to-sprain.md, and
     * every difference described there is exercised here.
     */
    public function testEveryDifferenceIsDocumentedAndExercised(): void
    {
        $document = file_get_contents(self::DIFFERENCES_DOCUMENT);
        $this->assertIsString($document);
        preg_match_all('/^### (D\d+)\b/m', $document, $matches);
        $documented = array_values(array_unique($matches[1]));
        sort($documented);

        // D1 is checked on every bill, D10 by its own test
        $exercised = ['D1', 'D10'];
        foreach (self::matrix() as [$case]) {
            if (null !== $case->difference) {
                $exercised[] = $case->difference;
            }
        }

        $exercised = array_values(array_unique($exercised));
        sort($exercised);

        $this->assertSame($documented, $exercised);
    }

    /**
     * @return iterable<string, array{BillCase}>
     */
    public static function matrix(): iterable
    {
        yield from self::acceptedInChf();
        yield from self::acceptedInEur();
        yield from self::acceptedEdgeCases();
        yield from self::rejected();
    }

    /**
     * CHF: every reference type with its account, three amounts (open, the smallest, the
     * largest - IG 2.3, 4.2.2, `Amt`), with and without debtor, with an empty and a
     * 140-character message (`Ustrd`); the creditor and debtor addresses rotate through
     * their variants.
     *
     * @return iterable<string, array{BillCase}>
     */
    private static function acceptedInChf(): iterable
    {
        $creditors = self::creditors();
        $debtors = self::debtors();
        $index = 0;

        foreach (self::referencesInChf() as $referenceLabel => [$reference, $account]) {
            foreach (self::amounts() as $amountLabel => $amount) {
                foreach ([false, true] as $withDebtor) {
                    foreach (self::messages() as $messageLabel => $message) {
                        $creditorLabel = array_keys($creditors)[$index % count($creditors)];
                        $debtorLabel = array_keys($debtors)[$index % count($debtors)];
                        ++$index;

                        $label = sprintf(
                            'CHF %s, %s, creditor %s, %s, message %s',
                            $referenceLabel,
                            $amountLabel,
                            $creditorLabel,
                            $withDebtor ? 'debtor '.$debtorLabel : 'no debtor',
                            $messageLabel,
                        );

                        yield $label => [new BillCase($creditors[$creditorLabel], $withDebtor ? $debtors[$debtorLabel] : null, $account, $amount, $reference, $message)];
                    }
                }
            }
        }
    }

    /**
     * EUR (IG 2.3, 4.2.2, `Ccy`): only with a Creditor Reference or without a reference
     * (IG 2.4, 2.12.1), with and without debtor and message. The notices of
     * Validator::notices() are hints, not violations: the strict payload is unchanged.
     *
     * @return iterable<string, array{BillCase}>
     */
    private static function acceptedInEur(): iterable
    {
        $amounts = array_values(self::amounts());
        $index = 0;

        foreach (['SCOR' => self::SCOR, 'NON' => null] as $referenceLabel => $reference) {
            foreach ([false, true] as $withDebtor) {
                foreach (self::messages() as $messageLabel => $message) {
                    $amount = $amounts[$index % count($amounts)];
                    ++$index;

                    $label = sprintf('EUR %s, %s, message %s', $referenceLabel, $withDebtor ? 'debtor' : 'no debtor', $messageLabel);

                    yield $label => [new BillCase(self::creditor(), $withDebtor ? self::debtors()['foreign'] : null, self::IBAN, $amount, $reference, $message, 'EUR')];
                }
            }
        }
    }

    /**
     * @return iterable<string, array{BillCase}>
     */
    private static function acceptedEdgeCases(): iterable
    {
        // IG 2.3, 4.2.2: every field at its maximum length, counted in characters
        yield 'fields at their maximum length' => [new BillCase(
            Party::structured(str_repeat('ä', 70), str_repeat('Ü', 70), str_repeat('9', 16), str_repeat('8', 16), str_repeat('é', 35)),
            Party::structured(str_repeat('Ș', 70), str_repeat('ț', 70), str_repeat('b', 16), str_repeat('7', 16), str_repeat('ő', 35)),
            self::QR_IBAN,
            1,
            self::QRR,
            str_repeat('€', 140),
        )];

        // IG 2.3, 4.2.2, IBAN and Ref: both are encoded without whitespace
        yield 'IBAN and reference grouped as printed' => [new BillCase(self::creditor(), null, 'CH44 3199 9123 0008 8901 2', 100, '21 00000 00003 13947 14300 09017', '')];

        // D12: we upper-case a Creditor Reference, the form in which it is encoded (IG 2.3,
        // 4.2.2, Ref; ISO 11649); sprain writes it as entered
        yield 'Creditor Reference in lower case' => [new BillCase(self::creditor(), null, self::IBAN, 100, 'rf18539007547034', '', sprain: BillCase::SPRAIN_KEEPS, probe: 'rf18539007547034', difference: 'D12')];

        yield 'generated QR reference with prefix' => [new BillCase(self::creditor(), self::debtors()['street'], self::QR_IBAN, 42_50, QrReference::generate('12026000042', '123456'), 'Rechnung 2026-0042')];

        // D4: strict mode changes no data (E-QB4); sprain trims and collapses blanks
        yield 'blanks kept as given' => [new BillCase(Party::structured(' Max  Muster ', 'Musterstrasse', '1', '8000', 'Seldwyla'), null, self::IBAN, 100, null, '', sprain: BillCase::SPRAIN_CHANGES, probe: ' Max  Muster ', difference: 'D4', sprainWrites: 'Max Muster')];

        // D5: we upper-case the IBAN, the form in which it is encoded (IG 2.3, 4.2.2, IBAN)
        yield 'IBAN in lower case' => [new BillCase(self::creditor(), null, 'ch5800791123000889012', 100, null, '', sprain: BillCase::SPRAIN_REJECTS, difference: 'D5')];
    }

    /**
     * The strict-mode rejections (QB.6 §6): each asserts our violations and records what
     * sprain does with the same data.
     *
     * @return iterable<string, array{BillCase}>
     */
    private static function rejected(): iterable
    {
        // D2 - charset (IG 2.3, 4.1.1): we reject, sprain strips the character
        yield 'Cyrillic creditor name' => [self::reject(['creditor.name:charset'], BillCase::SPRAIN_CHANGES, 'Ivan Иванов', 'D2', writes: 'Ivan ', creditor: Party::structured('Ivan Иванов', 'Musterstrasse', '1', '8000', 'Seldwyla'))];
        yield 'emoji in the message' => [self::reject(['message:charset'], BillCase::SPRAIN_CHANGES, 'Thanks 😀', 'D2', writes: 'Thanks ', message: 'Thanks 😀')];
        yield 'en dash in the street' => [self::reject(['creditor.street:charset'], BillCase::SPRAIN_CHANGES, 'Route de Genève – Est', 'D2', writes: 'Route de Genève  Est', creditor: Party::structured('Robert Schneider AG', 'Route de Genève – Est', '7', '1204', 'Genève'))];
        yield 'typographic apostrophe in the debtor name' => [self::reject(['debtor.name:charset'], BillCase::SPRAIN_CHANGES, 'L’Atelier Sàrl', 'D2', writes: 'LAtelier Sàrl', debtor: Party::structured('L’Atelier Sàrl', 'Rue du Lac', '3', '1003', 'Lausanne'))];

        // D3 - line breaks and tabs (IG 2.3, 4.1.1, 4.1.4): we reject, sprain makes them blanks;
        // without checks we write a blank too, so no value breaks a line
        yield 'line feed in the creditor name' => [self::reject(['creditor.name:line_break'], BillCase::SPRAIN_CHANGES, "Max\nMuster", 'D3', writes: 'Max Muster', oursWrites: 'Max Muster', creditor: Party::structured("Max\nMuster", 'Musterstrasse', '1', '8000', 'Seldwyla'))];
        yield 'tab in the message' => [self::reject(['message:line_break'], BillCase::SPRAIN_CHANGES, "Order\t4711", 'D3', writes: 'Order 4711', oursWrites: 'Order 4711', message: "Order\t4711")];
        yield 'CR LF in the debtor street' => [self::reject(['debtor.street:line_break'], BillCase::SPRAIN_CHANGES, "Grosse\r\nMarktgasse", 'D3', writes: 'Grosse Marktgasse', oursWrites: 'Grosse Marktgasse', debtor: Party::structured('Pia Rutschmann', "Grosse\r\nMarktgasse", '28', '9400', 'Rorschach'))];

        // too_long (IG 2.3, 4.2.2): both reject, but see D11 for the message
        yield 'creditor name of 71 characters' => [self::reject(['creditor.name:too_long'], creditor: Party::structured(str_repeat('a', 71), null, null, '8000', 'Seldwyla'))];
        yield 'creditor street of 71 characters' => [self::reject(['creditor.street:too_long'], creditor: Party::structured('Max Muster', str_repeat('s', 71), '1', '8000', 'Seldwyla'))];
        yield 'debtor building number of 17 characters' => [self::reject(['debtor.building_number:too_long'], debtor: Party::structured('Pia Rutschmann', 'Grosse Marktgasse', str_repeat('2', 17), '9400', 'Rorschach'))];
        yield 'creditor postal code of 17 characters' => [self::reject(['creditor.postal_code:too_long'], creditor: Party::structured('Max Muster', null, null, str_repeat('8', 17), 'Seldwyla'))];
        yield 'debtor city of 36 characters' => [self::reject(['debtor.city:too_long'], debtor: Party::structured('Pia Rutschmann', null, null, '9400', str_repeat('ö', 36)))];
        // D11 - sprain does not validate the additional information it encodes
        yield 'message of 141 characters' => [self::reject(['message:too_long'], BillCase::SPRAIN_KEEPS, str_repeat('m', 141), 'D11', message: str_repeat('m', 141))];

        // required (IG 2.3, 4.2.2 M/D; 4.1.5): both reject
        yield 'creditor without town' => [self::reject(['creditor.city:required'], creditor: Party::structured('Max Muster', 'Musterstrasse', '1', '8000'))];
        yield 'creditor without name' => [self::reject(['creditor.name:required'], creditor: Party::structured('', 'Musterstrasse', '1', '8000', 'Seldwyla'))];
        yield 'debtor with a name only' => [self::reject(['debtor.postal_code:required', 'debtor.city:required'], debtor: Party::structured('Hans Muster'))];

        // country (IG 2.3, 4.2.2, Ctry): both reject an unassigned code; D6 - sprain upper-cases
        yield 'country XX' => [self::reject(['creditor.country:country'], creditor: Party::structured('Max Muster', null, null, '8000', 'Seldwyla', 'XX'))];
        yield 'country in lower case' => [self::reject(['creditor.country:country'], BillCase::SPRAIN_CHANGES, 'ch', 'D6', writes: 'CH', creditor: new Party('Max Muster', postalCode: '8000', city: 'Seldwyla', countryCode: 'ch'))];
        yield 'currency in lower case' => [self::reject(['currency:currency'], BillCase::SPRAIN_CHANGES, 'chf', 'D6', writes: 'CHF', currency: 'chf')];
        yield 'currency USD' => [self::reject(['currency:currency'], currency: 'USD')];

        // amount (IG 2.3, 4.2.2, Amt: 0.01 to 999 999 999.99); D7 - sprain writes 0.00
        yield 'amount 0' => [self::reject(['amount:amount'], BillCase::SPRAIN_KEEPS, '0.00', 'D7', amount: 0)];
        yield 'amount -0.01' => [self::reject(['amount:amount'], amount: -1)];
        yield 'amount 1 000 000 000.00' => [self::reject(['amount:amount'], amount: Payload::MAX_AMOUNT + 1)];

        // reference (IG 2.3, 4.2.2, Ref); D8 - sprain checks only length and characters of a QRR
        yield 'QR reference with a wrong check digit' => [self::reject(['reference:reference'], BillCase::SPRAIN_KEEPS, '210000000003139471430009018', 'D8', account: self::QR_IBAN, reference: '210000000003139471430009018')];
        yield 'QR reference of zeros only' => [self::reject(['reference:reference'], BillCase::SPRAIN_KEEPS, str_repeat('0', 27), 'D8', account: self::QR_IBAN, reference: str_repeat('0', 27))];
        yield 'QR reference of 26 digits' => [self::reject(['reference:reference'], account: self::QR_IBAN, reference: '21000000000313947143000901')];
        yield 'Creditor Reference with wrong check digits' => [self::reject(['reference:reference'], reference: 'RF19539007547034')];
        // D9 - IG 2.4, 2.12.1: the QR reference is for CHF only
        yield 'QR reference in EUR' => [self::reject(['reference:reference'], BillCase::SPRAIN_KEEPS, self::QRR, 'D9', account: self::QR_IBAN, reference: self::QRR, currency: 'EUR')];

        // account (IG 2.3, 4.2.2, IBAN and Tp; 2.12.2): both reject
        yield 'QR reference on a plain IBAN' => [self::reject(['account:account'], reference: self::QRR)];
        yield 'Creditor Reference on a QR-IBAN' => [self::reject(['account:account'], account: self::QR_IBAN, reference: self::SCOR)];
        yield 'no reference on a QR-IBAN' => [self::reject(['account:account'], account: self::QR_IBAN)];
        yield 'IBAN with a wrong check digit' => [self::reject(['account:account'], account: 'CH5800791123000889013')];
        yield 'German IBAN' => [self::reject(['account:account'], account: 'DE89370400440532013000')];

        // no early exit (QB.5 §6): all three faults are reported
        yield 'three faults at once' => [self::reject(['creditor.name:too_long', 'amount:amount', 'reference:reference'], creditor: Party::structured(str_repeat('a', 71), null, null, '8000', 'Seldwyla'), amount: 0, reference: 'RF19539007547034')];
    }

    /**
     * @param list<string> $violations
     */
    private static function reject(
        array $violations,
        string $sprain = BillCase::SPRAIN_REJECTS,
        ?string $probe = null,
        ?string $difference = null,
        ?string $writes = null,
        ?string $oursWrites = null,
        ?Party $creditor = null,
        ?Party $debtor = null,
        string $account = self::IBAN,
        ?int $amount = 100,
        ?string $reference = null,
        string $message = '',
        string $currency = 'CHF',
    ): BillCase {
        return new BillCase($creditor ?? self::creditor(), $debtor, $account, $amount, $reference, $message, $currency, $violations, $sprain, $probe, $difference, $writes, $oursWrites);
    }

    /**
     * The payload holds the value as one whole line - or, for a value with a line break,
     * as consecutive lines.
     */
    private function assertHasLine(string $value, string $payload, string $message = ''): void
    {
        $this->assertStringContainsString("\n".$value."\n", "\n".$payload."\n", $message);
    }

    private function assertRejected(BillCase $case): void
    {
        try {
            $case->ours();
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertSame($case->violations, $this->codes($invalidQrBillException->violations));

            return;
        }

        $this->fail('Our strict mode accepts a bill it is expected to reject.');
    }

    /**
     * @param list<Violation> $violations
     *
     * @return list<string>
     */
    private function codes(array $violations): array
    {
        return array_map(static fn (Violation $violation): string => $violation->field.':'.$violation->code, $violations);
    }

    /**
     * The only normalisation of the comparison: one line separator (IG 2.3, 4.1.4 permits
     * CR + LF and LF). Applied to sprain's payload only - ours always separates with LF,
     * and a CR LF inside one of our values is data, not a separator (D3).
     */
    private function lf(string $payload): string
    {
        return str_replace("\r\n", "\n", $payload);
    }

    /**
     * D1: our payload ends with the three status-A elements as empty lines, as in the
     * examples of IG 2.3/2.4, Annex A; sprain omits them (4.1.4). Asserted on every bill,
     * then removed for the comparison.
     */
    private function withoutTrailingAdditionalElements(string $payload): string
    {
        self::assertStringEndsWith("\nEPD".self::TRAILING_ADDITIONAL_ELEMENTS, $payload);

        return substr($payload, 0, -strlen(self::TRAILING_ADDITIONAL_ELEMENTS));
    }

    private static function creditor(): Party
    {
        return Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');
    }

    /**
     * @return array<string, Party>
     */
    private static function creditors(): array
    {
        return [
            'with street and number' => self::creditor(),
            'with street, without number' => Party::structured('Muster Stiftung', 'Postfach', null, '3001', 'Bern'),
            'without street' => Party::structured('Gemeinde Seldwyla', null, null, '8000', 'Seldwyla'),
            'with umlauts' => Party::structured('Müller & Söhne Bäckerei', 'Hauptstrasse', '12a', '8001', 'Zürich'),
            'with Latin Extended-A' => Party::structured('Ștefan Țurcanu & Łukasz Żółć', "Rue de l'Église", '5bis', '1204', 'Genève'),
            'in Liechtenstein' => Party::structured('Max Muster & Söhne', 'Musterstrasse', '123', '9490', 'Vaduz', 'LI'),
        ];
    }

    /**
     * @return array<string, Party>
     */
    private static function debtors(): array
    {
        return [
            'street' => Party::structured('Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse', '28', '9400', 'Rorschach'),
            'no street' => Party::structured('Simon Muster', null, null, '8000', 'Seldwyla'),
            'foreign' => Party::structured('Sarah Beispiel', 'Musterstrasse', '1', '78462', 'Konstanz', 'DE'),
        ];
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    private static function referencesInChf(): array
    {
        return [
            'QRR' => [self::QRR, self::QR_IBAN],
            'SCOR' => [self::SCOR, self::IBAN],
            'NON' => [null, self::IBAN],
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private static function amounts(): array
    {
        return [
            'open amount' => null,
            '0.01' => 1,
            '999 999 999.99' => Payload::MAX_AMOUNT,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return [
            'empty' => '',
            // 140 characters from the whole set: Latin-1 and Extended-A letters, « », €
            '140 characters' => mb_substr(str_repeat('Rechnung Nr. 2026-0042 für «Gartenmöbel» à € 1 234.50, Ærø Ålesund Œuvre Ğüneş Ťřešň · ', 2), 0, 140, 'UTF-8'),
        ];
    }
}
