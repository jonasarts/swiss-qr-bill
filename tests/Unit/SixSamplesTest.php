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

use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\CreditorReference;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The example bills of the SIX Implementation Guidelines QR-bill 2.3 and 2.4, Annex A
 * (Tables 17-22), rebuilt in Mode::STRICT from their data - no parser involved - must
 * give the published payload byte for byte (QB.6 §4.4) - examples 1, 3, 5 and 6 in
 * full, example 2 up to the trailer (billing information and alternative procedures are
 * out of scope) and example 4 with the one element the IG got wrong. Sources and
 * transcription rules: tests/fixtures/six-samples/README.md.
 */
final class SixSamplesTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../fixtures/six-samples/';

    private const string EXAMPLE_4_IBAN = 'CH5800791123000889012';

    private const string EXAMPLE_4_REFERENCE = 'RF720191230100405JSH0438';

    /**
     * The elements after the trailer EPD: billing information and the two alternative
     * procedures (IG 2.3, 4.2.2, `StrdBkgInf`, `AltPmt`), which the library writes empty.
     */
    private const LINES_UP_TO_TRAILER = Payload::LINE_COUNT - 3;

    #[DataProvider('sampleProvider')]
    public function testTheStrictRebuildIsThePublishedPayload(string $fixture, QrBill $bill): void
    {
        $this->assertSame($this->fixture($fixture), $bill->qrPayload());
    }

    /**
     * @return iterable<string, array{string, QrBill}>
     */
    public static function sampleProvider(): iterable
    {
        foreach (['2.3', '2.4'] as $version) {
            $sampleCompany = '2.4' === $version ? 'Max Muster & Söhne (sample company)' : 'Max Muster & Söhne';

            // Example 1: QR reference on a QR-IBAN, with debtor and message
            yield sprintf('IG %s example 1', $version) => [sprintf('ig-%s-example-1.txt', $version), self::bill(
                self::sampleCompany('Max Muster & Söhne (sample company)', '8000', 'Seldwyla', 'CH'),
                self::simonMuster(),
                'CH6431961000004421557',
                50_00,
                '000008207791225857421286694',
                'Payment of travel',
            )];

            // Example 3: no amount (donation), no debtor, no reference, creditor without building number
            yield sprintf('IG %s example 3', $version) => [sprintf('ig-%s-example-3.txt', $version), self::bill(
                Party::structured('Muster Stiftung (sample foundation)', '2.4' === $version ? 'P.O. box' : 'P.O. Box', null, '3001', 'Bern'),
                new Party(''),
                'CH5204835012345671000',
                null,
                null,
                null,
            )];

            // Example 5: creditor in Liechtenstein
            yield sprintf('IG %s example 5', $version) => [sprintf('ig-%s-example-5.txt', $version), self::bill(
                self::sampleCompany($sampleCompany, '9490', 'Vaduz', 'LI'),
                self::sarahBeispiel('8000', 'Seldwyla', 'CH'),
                'CH5800791123000889012',
                199_95,
                'RF18539007547034',
                null,
            )];

            // Example 6: debtor in Germany
            yield sprintf('IG %s example 6', $version) => [sprintf('ig-%s-example-6.txt', $version), self::bill(
                self::sampleCompany($sampleCompany, '8000', 'Seldwyla', 'CH'),
                self::sarahBeispiel('78462', 'Konstanz', 'DE'),
                'CH5800791123000889012',
                199_95,
                'RF18539007547034',
                null,
            )];
        }
    }

    /**
     * Example 4's Creditor Reference "RF720191230100405JSH0438" has wrong check digits in
     * IG 2.3 and 2.4 alike (the remainder is 49, not 1; the payload "0191230100405JSH0438"
     * gives "RF24..."), so the strict mode rejects it (IG 2.3, 4.2.2, `Ref`; ISO 11649) -
     * with this one violation only. The same data written without checks is the published
     * payload, so every other element is laid out as the IG shows it.
     */
    #[DataProvider('versionProvider')]
    public function testExampleFourHasAnInvalidCreditorReference(string $version): void
    {
        $creditor = Party::structured('Muster Krankenkasse (sample health insurer)', 'Musterstrasse', '12', '8000', 'Seldwyla');
        $debtor = self::sarahBeispiel('8000', 'Seldwyla', 'CH');

        try {
            self::bill($creditor, $debtor, self::EXAMPLE_4_IBAN, 211_00, self::EXAMPLE_4_REFERENCE, null);
            $this->fail('The strict mode accepts the Creditor Reference of IG example 4.');
        } catch (InvalidQrBillException $invalidQrBillException) {
            $this->assertSame(
                ['reference:'.Violation::REFERENCE],
                array_map(static fn (Violation $violation): string => $violation->field.':'.$violation->code, $invalidQrBillException->violations),
            );
        }

        $this->assertFalse(CreditorReference::isValid(self::EXAMPLE_4_REFERENCE));
        $this->assertSame('RF240191230100405JSH0438', CreditorReference::generate('0191230100405JSH0438'));
        $this->assertSame(
            $this->fixture(sprintf('ig-%s-example-4.txt', $version)),
            Payload::encode(AddressType::STRUCTURED, self::EXAMPLE_4_IBAN, $creditor, $debtor, 211_00, self::EXAMPLE_4_REFERENCE, null, Payload::CURRENCY),
        );
    }

    /**
     * Example 2 carries billing information and an alternative procedure, which the library
     * does not write (README, scope). Up to the trailer EPD, the rebuild is the published
     * payload; the billing information and alternative procedure lines stay empty.
     */
    #[DataProvider('versionProvider')]
    public function testExampleTwoMatchesUpToTheTrailer(string $version): void
    {
        $bill = self::bill(
            self::sampleCompany('Max Muster & Söhne (sample company)', '8000', 'Seldwyla', 'CH'),
            self::simonMuster(),
            'CH4431999123000889012',
            1949_75,
            '210000000003139471430009017',
            'Order from 15.10.2020',
        );

        $published = explode("\n", $this->fixture(sprintf('ig-%s-example-2.txt', $version)));
        $ours = explode("\n", $bill->qrPayload());

        $this->assertCount(Payload::LINE_COUNT, $published);
        $this->assertSame(array_slice($published, 0, self::LINES_UP_TO_TRAILER), array_slice($ours, 0, self::LINES_UP_TO_TRAILER));
        $this->assertSame(['', '', ''], array_slice($ours, self::LINES_UP_TO_TRAILER));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function versionProvider(): iterable
    {
        yield 'IG 2.3' => ['2.3'];
        yield 'IG 2.4' => ['2.4'];
    }

    /**
     * Every fixture holds the 34 elements of IG 4.2.2 - a guard against a transcription
     * that dropped or added a line.
     */
    public function testEveryFixtureHasThirtyFourElements(): void
    {
        $files = glob(self::FIXTURES.'*.txt');
        $this->assertIsArray($files);
        $this->assertCount(12, $files);

        foreach ($files as $file) {
            $payload = file_get_contents($file);
            $this->assertIsString($payload);
            $this->assertCount(Payload::LINE_COUNT, explode("\n", $payload), basename($file));
        }
    }

    private function fixture(string $name): string
    {
        $payload = file_get_contents(self::FIXTURES.$name);
        self::assertIsString($payload);

        return $payload;
    }

    private static function bill(Party $creditor, Party $debtor, string $account, ?int $amount, ?string $reference, ?string $message): QrBill
    {
        return QrBill::create(AddressType::STRUCTURED, $creditor, $debtor, $account, $account, $amount, $reference, $message, Mode::STRICT);
    }

    private static function sampleCompany(string $name, string $postalCode, string $city, string $country): Party
    {
        return Party::structured($name, 'Musterstrasse', '123', $postalCode, $city, $country);
    }

    private static function simonMuster(): Party
    {
        return Party::structured('Simon Muster', 'Musterstrasse', '1', '8000', 'Seldwyla');
    }

    private static function sarahBeispiel(string $postalCode, string $city, string $country): Party
    {
        return Party::structured('Sarah Beispiel', 'Musterstrasse', '1', $postalCode, $city, $country);
    }
}
