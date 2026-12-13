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
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Golden-master tests locking the SPC (Swiss QR-bill) payload byte layout,
 * including the empty lines mandated by the standard. If these fail, the QR
 * content changed — review against the QR-bill spec before updating fixtures.
 *
 * Moved from tcpdf2-bundle 8.5.1 (QrPayloadTest). The bundle's PDFHelper::getQrDataS()
 * is a thin wrapper over the payload builder with the structured address type and the
 * party constructor; its calls are written out as that builder call here. The test of the
 * printed information blocks stays in the bundle, which renders them.
 */
final class PayloadTest extends TestCase
{
    public function testGetQrDataSMatchesGolden(): void
    {
        $expected = file_get_contents(__DIR__.'/../fixtures/qr_s_example.txt');

        $actual = $this->qrDataS(
            'CH5800791123000889012',
            'Robert Schneider AG',
            'Rue du Lac',
            '1268/2/22',
            '2501',
            'Biel',
            'CH',
            null,
            'Pia-Maria Rutschmann-Schnyder',
            'Grosse Marktgasse',
            '28',
            '9400',
            'Rorschach',
            'CH',
            '',
            '',
        );

        $this->assertSame($expected, $actual);
    }

    public function testGetQrDataKMatchesGolden(): void
    {
        $expected = file_get_contents(__DIR__.'/../fixtures/qr_k_example.txt');

        $actual = Payload::build(
            AddressType::COMBINED,
            'CH4431999123000889012',
            new Party(
                name: 'Robert Schneider AG',
                addressLine1: 'Rue du Lac 1268',
                addressLine2: '2501 Biel',
                countryCode: 'CH',
            ),
            new Party(
                name: 'Pia-Maria Rutschmann-Schnyder',
                addressLine1: 'Grosse Marktgasse 28',
                addressLine2: '9400 Rorschach',
                countryCode: 'CH',
            ),
            199700,
            '210000000003139471430009017',
            'Order from 15.06.2026',
        );

        $this->assertSame($expected, $actual);
    }

    public function testReferenceTypeIsQrrWhenReferencePresent(): void
    {
        $payload = $this->qrDataS(
            'CH5800791123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', 100,
            'Sender', 'St', '2', '9400', 'City', 'CH', '210000000003139471430009017', '',
        );

        $this->assertStringContainsString("\nQRR\n", $payload);
    }

    public function testReferenceTypeIsNonWhenReferenceEmpty(): void
    {
        $payload = $this->qrDataS(
            'CH5800791123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', 100,
            'Sender', 'St', '2', '9400', 'City', 'CH', '', '',
        );

        $this->assertStringContainsString("\nNON\n", $payload);
    }

    /**
     * Implementation Guidelines 2.3, chapter 4.2.2, element Ref: "The element must not be
     * filled in for the reference type NON." A value that does not qualify as a reference
     * must therefore not be carried over into the reference line.
     */
    public function testReferenceLineIsEmptyWhenTypeIsNon(): void
    {
        foreach (['', '0', null] as $reference) {
            $payload = Payload::build(
                AddressType::STRUCTURED,
                'CH5800791123000889012',
                new Party(name: 'R', street: 'S', buildingNumber: '1', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
                new Party(name: 'Sender', countryCode: 'CH'),
                100,
                $reference,
                '',
            );

            $this->assertStringContainsString("\nNON\n\n", $payload, sprintf('reference %s', var_export($reference, true)));
        }
    }

    /**
     * The 34 elements of the Swiss QR Code, chapter 4.2.2 and Annex A: four header
     * elements, 7 per party for creditor, ultimate creditor and ultimate debtor, amount
     * and currency, reference type and reference, the unstructured message, the "EPD"
     * trailer, billing information and the two alternative-procedure elements.
     */
    #[DataProvider('addressTypeProvider')]
    public function testPayloadHasThirtyFourElements(AddressType $addressType): void
    {
        $payload = Payload::build(
            $addressType,
            'CH5800791123000889012',
            new Party(name: 'R', addressLine1: 'A1', street: 'S', buildingNumber: '1', postalCode: '2501', city: 'Biel', countryCode: 'CH'),
            new Party(name: 'Sender', addressLine1: 'A1', street: 'St', buildingNumber: '2', postalCode: '9400', city: 'City', countryCode: 'CH'),
            100,
            '210000000003139471430009017',
            'Subject',
        );

        $lines = explode("\n", $payload);

        $this->assertCount(Payload::LINE_COUNT, $lines);
        $this->assertSame(34, Payload::LINE_COUNT);

        // the seven positionally required, always empty "ultimate creditor" elements
        $this->assertSame(array_fill(0, 7, ''), \array_slice($lines, 11, 7));

        // the trailer, followed by billing information and the two alternative procedures
        $this->assertSame('EPD', $lines[30]);
        $this->assertSame(['', '', ''], \array_slice($lines, 31, 3));
    }

    /**
     * @return iterable<string, array{0: AddressType}>
     */
    public static function addressTypeProvider(): iterable
    {
        yield 'structured' => [AddressType::STRUCTURED];
        yield 'combined' => [AddressType::COMBINED];
    }

    public function testPayloadStartsWithSpcHeader(): void
    {
        $payload = $this->qrDataS(
            'CH5800791123000889012', 'R', 'S', '1', '2501', 'Biel', 'CH', null,
            'Sender', 'St', '2', '9400', 'City', 'CH', '', '',
        );

        $this->assertStringStartsWith("SPC\n0200\n1\n", $payload);
        $this->assertSame(34, substr_count($payload, "\n") + 1);
    }

    /**
     * A reference is often copied from a printed bill, grouped. Neither reference type
     * allows whitespace (Implementation Guidelines 2.3, 4.2.2, element Ref: QRR is 27
     * digits, SCOR up to 25 alphanumerics), so whitespace anywhere in the input must leave
     * both the encoded and the printed reference exactly as for the compact form.
     *
     * Swept over every insertion point and several kinds of whitespace, through both the
     * bill and the payload builder.
     */
    #[DataProvider('compactReferenceProvider')]
    public function testWhitespaceInTheReferenceIsIgnored(string $compact): void
    {
        $expected = $this->referenceAsBuilt($compact);

        foreach (['', ' ', "\t", '   ', "\u{00A0}"] as $space) {
            for ($i = 0, $n = \strlen($compact); $i <= $n; ++$i) {
                $reference = substr($compact, 0, $i).$space.substr($compact, $i).' ';

                $this->assertSame($expected, $this->referenceAsBuilt($reference), sprintf('reference %s', json_encode($reference)));
            }
        }
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function compactReferenceProvider(): iterable
    {
        yield 'QRR' => ['210000000003139471430009017'];
        yield 'SCOR' => ['RF18539007547034'];
    }

    /**
     * The QR payload is plain text and must NOT be escaped - a bank scanner reads the
     * bytes, not HTML.
     */
    public function testQrPayloadIsNotEscaped(): void
    {
        $payload = Payload::build(
            AddressType::COMBINED,
            'CH4431999123000889012',
            new Party(name: 'A&B', countryCode: 'CH'),
            new Party(name: 'C&D', countryCode: 'CH'),
            null,
            '',
            '',
        );

        $this->assertStringContainsString("\nA&B\n", $payload);
        $this->assertStringNotContainsString('&amp;', $payload);
    }

    /**
     * The reference as the bill encodes it, as it prints it, and as the payload builder
     * encodes it.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function referenceAsBuilt(string $reference): array
    {
        $recipient = new Party(name: 'R', street: 'S', buildingNumber: '1', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $sender = new Party(name: 'Sender', countryCode: 'CH');

        $bill = QrBill::create(AddressType::STRUCTURED, $recipient, $sender, 'CH4431999123000889012', 'CH5800791123000889012', 100, $reference, '');
        $direct = Payload::build(AddressType::STRUCTURED, 'CH4431999123000889012', $recipient, $sender, 100, $reference, '');

        return [
            explode("\n", $bill->qrPayload())[28],
            $bill->referenceFormatted,
            explode("\n", $direct)[28],
        ];
    }

    /**
     * What tcpdf2-bundle 8.5.1's PDFHelper::getQrDataS() does: the payload builder with
     * the structured address type and both parties built as given.
     */
    private function qrDataS(
        string $iban,
        string $recipientName,
        string $recipientStreet,
        string $recipientBuildingNumber,
        string $recipientPostalCode,
        string $recipientCity,
        string $recipientCountryCode,
        ?int $amount,
        string $senderName,
        string $senderStreet,
        string $senderBuildingNumber,
        string $senderPostalCode,
        string $senderCity,
        string $senderCountryCode,
        ?string $reference,
        ?string $subject,
    ): string {
        return Payload::build(
            AddressType::STRUCTURED,
            $iban,
            new Party(
                name: $recipientName,
                street: $recipientStreet,
                buildingNumber: $recipientBuildingNumber,
                postalCode: $recipientPostalCode,
                city: $recipientCity,
                countryCode: $recipientCountryCode,
            ),
            new Party(
                name: $senderName,
                street: $senderStreet,
                buildingNumber: $senderBuildingNumber,
                postalCode: $senderPostalCode,
                city: $senderCity,
                countryCode: $senderCountryCode,
            ),
            $amount,
            $reference,
            $subject,
        );
    }
}
