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
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The lenient mode encodes exactly what tcpdf2-bundle 8.5.1 encodes (decision E-QB4;
 * risk "lenient mode deviates", prerequisite QB, README §8).
 *
 * Each bill is one of the bundle's own test bills, built the way the bundle's positional
 * entry point builds it (PDFHelper::prepareQrCodeEsr(): both parties through
 * EsrParty::truncated(), then EsrBill::create()). The expected payloads are not computed
 * here: they are the strings the bundle drew into the QR code of its golden layout
 * fixtures (tests/fixtures/esr_layout_*.txt, drawQrCode()), extracted byte for byte into
 * tests/fixtures/golden/, plus its payload fixture qr_s_example.txt. Never regenerate
 * them from this library.
 */
final class GoldenPayloadTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    /**
     * @param array{0: string, 1: string|null, 2: string|null, 3: string|null, 4: string|null, 5: string|null, 6: string|null, 7: string} $recipient
     * @param array{0: string, 1: string|null, 2: string|null, 3: string|null, 4: string|null, 5: string|null, 6: string|null, 7: string} $sender
     */
    #[DataProvider('billProvider')]
    public function testThePayloadIsTheBundles(string $fixture, AddressType $addressType, array $recipient, array $sender, ?int $amount, ?string $reference, ?string $subject): void
    {
        $bill = QrBill::create(
            $addressType,
            Party::truncated(...$recipient),
            Party::truncated(...$sender),
            self::QR_IBAN,
            self::IBAN,
            $amount,
            $reference,
            $subject,
        );

        $this->assertSame(file_get_contents(__DIR__.'/../fixtures/'.$fixture), $bill->qrPayload());
    }

    /**
     * Parties as [name, addressLine1, addressLine2, street, buildingNumber, postalCode,
     * city, countryCode].
     *
     * @return iterable<string, array{0: string, 1: AddressType, 2: array{0: string, 1: string|null, 2: string|null, 3: string|null, 4: string|null, 5: string|null, 6: string|null, 7: string}, 3: array{0: string, 1: string|null, 2: string|null, 3: string|null, 4: string|null, 5: string|null, 6: string|null, 7: string}, 4: int|null, 5: string|null, 6: string|null}>
     */
    public static function billProvider(): iterable
    {
        $creditorS = ['Robert Schneider AG', null, null, 'Rue du Lac', '1268', '2501', 'Biel', 'CH'];
        $creditorK = ['Robert Schneider AG', 'Rue du Lac 1268', '2501 Biel', null, null, null, null, 'CH'];
        $noDebtor = ['', null, null, null, null, null, null, 'CH'];

        // EsrLayoutTest 'structured': type S, debtor, amount, QR reference, message
        yield 'S with debtor, QRR' => ['golden/s_full.txt', AddressType::STRUCTURED, $creditorS,
            ['Pia-Maria Rutschmann-Schnyder', null, null, 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'],
            199700, '210000000003139471430009017', 'Order from 15.06.2026'];

        // EsrLayoutTest 'combined': the same bill with combined addresses
        yield 'K with debtor, QRR' => ['golden/k_full.txt', AddressType::COMBINED, $creditorK,
            ['Pia-Maria Rutschmann-Schnyder', 'Grosse Marktgasse 28', '9400 Rorschach', null, null, null, null, 'CH'],
            199700, '210000000003139471430009017', 'Order from 15.06.2026'];

        // EsrLayoutTest 'open': no debtor, open amount, no reference
        yield 'S without debtor, NON, open amount' => ['golden/s_open.txt', AddressType::STRUCTURED,
            ['Robert Schneider AG & Co.', null, null, 'Rue du Lac', '1268', '2501', 'Biel', 'CH'],
            $noDebtor, null, null, null];

        // EsrLayoutTest 'open with reference': no debtor, open amount, QR reference
        yield 'S without debtor, QRR, open amount' => ['golden/s_open_ref.txt', AddressType::STRUCTURED, $creditorS,
            $noDebtor, null, '210000000003139471430009017', 'Order from 15.06.2026'];

        // EsrLayoutTest 'structured without payer address': named debtor, no address
        yield 'S with debtor name only, QRR' => ['golden/s_bare_payer.txt', AddressType::STRUCTURED, $creditorS,
            ['Pia Rutschmann', null, null, null, null, null, null, 'CH'],
            199700, '210000000003139471430009017', null];

        // QrPayloadTest::testGetQrDataSMatchesGolden: debtor, open amount, NON - settled
        // through the plain IBAN
        yield 'S with debtor, NON, open amount' => ['qr_s_example.txt', AddressType::STRUCTURED,
            ['Robert Schneider AG', null, null, 'Rue du Lac', '1268/2/22', '2501', 'Biel', 'CH'],
            ['Pia-Maria Rutschmann-Schnyder', null, null, 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'],
            null, '', ''];
    }
}
