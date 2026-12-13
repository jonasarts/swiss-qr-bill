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

use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Validation\Notice;
use jonasarts\SwissQrBill\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Validator::notices(): hints about valid bills in EUR whose data may not all reach the
 * creditor (IG 2.4, 4.2.2 UltmtDbtr / Ustrd, 4.3.3, 5.1.4) - never breaches.
 */
final class NoticeTest extends TestCase
{
    private const string QRR = '210000000003139471430009017';

    private const string SCOR = 'RF18539007547034';

    /**
     * Swept over both currencies, every reference type, an empty and a filled message and
     * every kind of debtor: a hint appears exactly where the IG 2.4 notes a possible loss -
     * an address in EUR, a message next to a structured reference in EUR - and nowhere in
     * CHF.
     */
    public function testHintsAppearExactlyWhereTheGuidelinesNoteALoss(): void
    {
        $debtors = [
            'none' => new Party(''),
            'name only' => new Party('Pia Rutschmann'),
            'full address' => Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach'),
        ];
        foreach (['street', 'buildingNumber', 'postalCode', 'city', 'addressLine1', 'addressLine2'] as $property) {
            $debtors['only '.$property] = new Party(...['name' => 'Pia Rutschmann', $property => 'x']);
        }

        $cases = 0;
        foreach (['CHF', 'EUR'] as $currency) {
            foreach ($debtors as $debtorName => $debtor) {
                foreach (['QRR' => self::QRR, 'SCOR' => self::SCOR, 'NON' => null, 'NON empty' => ''] as $referenceName => $reference) {
                    foreach (['', 'Order 42', null] as $subject) {
                        $expected = [];
                        if ('EUR' === $currency && !in_array($debtorName, ['none', 'name only'], true)) {
                            $expected[] = ['debtor', Notice::EUR_DEBTOR_ADDRESS];
                        }

                        if ('EUR' === $currency && in_array($referenceName, ['QRR', 'SCOR'], true) && 'Order 42' === $subject) {
                            $expected[] = ['message', Notice::EUR_MESSAGE_WITH_REFERENCE];
                        }

                        $notices = Validator::notices($debtor, $reference, $subject, $currency);
                        $this->assertSame(
                            $expected,
                            array_map(static fn (Notice $notice): array => [$notice->field, $notice->code], $notices),
                            sprintf('%s, %s, %s, %s', $currency, $debtorName, $referenceName, var_export($subject, true)),
                        );
                        ++$cases;
                    }
                }
            }
        }

        $this->assertSame(2 * 9 * 4 * 3, $cases);
    }

    public function testEachHintCitesItsNorm(): void
    {
        $notices = Validator::notices(Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach'), self::SCOR, 'Order 42', 'EUR');

        $this->assertSame(['IG 2.4, 4.2.2 UltmtDbtr; 5.1.4', 'IG 2.4, 4.2.2 Ustrd; 4.3.3'], array_map(static fn (Notice $notice): string => $notice->norm, $notices));
        foreach ($notices as $notice) {
            $this->assertStringContainsString('EUR', $notice->detail);
        }
    }

    /**
     * A hint never blocks: the strict mode builds the bill and encodes the data as given.
     */
    public function testTheStrictModeIgnoresHints(): void
    {
        $debtor = Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach');
        $this->assertCount(2, Validator::notices($debtor, self::SCOR, 'Order 42', 'EUR'));

        $bill = QrBill::create(AddressType::STRUCTURED, Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel'), $debtor, '', 'CH5800791123000889012', 100, self::SCOR, 'Order 42', Mode::STRICT, 'EUR');

        $lines = explode("\n", $bill->qrPayload());
        $this->assertSame('Grosse Marktgasse', $lines[22]);
        $this->assertSame('Order 42', $lines[29]);
    }
}
