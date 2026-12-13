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
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\TestCase;

/**
 * The payload does not depend on the process locale.
 *
 * Element `Amt` uses the full stop as decimal separator (Implementation Guidelines 2.3,
 * 4.2.2, Amt; 3.5.3). An application that sets LC_NUMERIC to a German or French locale
 * must still get "1997.00", never "1997,00" - a payload with a comma is invalid,
 * although every check passed.
 *
 * The test needs a locale with a decimal comma. Locally it is skipped when none is
 * installed; CI generates one, so there it must run and fails instead of skipping.
 */
final class LocaleIndependenceTest extends TestCase
{
    /**
     * Locales with a decimal comma, tried in order (not de_CH: its decimal point is ".").
     */
    private const array COMMA_LOCALES = ['de_DE.UTF-8', 'fr_FR.UTF-8', 'fr_CH.UTF-8', 'de_DE', 'fr_FR'];

    private string $previous = 'C';

    protected function setUp(): void
    {
        $this->previous = (string) setlocale(\LC_NUMERIC, '0');
    }

    protected function tearDown(): void
    {
        setlocale(\LC_NUMERIC, $this->previous);
    }

    public function testThePayloadIsTheSameUnderALocaleWithADecimalComma(): void
    {
        $amounts = [1, 99, 100, 199700, 123456789, Payload::MAX_AMOUNT];
        $expected = array_map($this->payload(...), $amounts);

        $this->useCommaLocale();

        $this->assertSame($expected, array_map($this->payload(...), $amounts));
        $this->assertSame('1997.00', explode("\n", $this->payload(199700))[18]);
        $this->assertSame('1997.00', explode("\n", Payload::build(AddressType::STRUCTURED, 'CH4431999123000889012', $this->party(), $this->party(), 199700, null, null))[18]);
    }

    private function useCommaLocale(): void
    {
        foreach (self::COMMA_LOCALES as $locale) {
            if (false !== setlocale(\LC_NUMERIC, $locale) && ',' === localeconv()['decimal_point']) {
                return;
            }
        }

        if (false !== getenv('GITHUB_ACTIONS')) {
            $this->fail('CI must provide a locale with a decimal comma (one of '.implode(', ', self::COMMA_LOCALES).').');
        }

        $this->markTestSkipped('No locale with a decimal comma is installed.');
    }

    private function payload(int $amount): string
    {
        return QrBill::create(AddressType::STRUCTURED, $this->party(), $this->party(), 'CH4431999123000889012', 'CH5800791123000889012', $amount, null, null, Mode::STRICT)->qrPayload();
    }

    private function party(): Party
    {
        return Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');
    }
}
