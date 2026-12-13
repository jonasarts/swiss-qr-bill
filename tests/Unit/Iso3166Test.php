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

use jonasarts\SwissQrBill\Internal\Iso3166;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Intl\Countries;

/**
 * The static ISO 3166-1 alpha-2 list in resources/ (QB.5 §4.2 "country"): generated once,
 * with source and date in its header.
 */
final class Iso3166Test extends TestCase
{
    private const string FILE = __DIR__.'/../../resources/iso-3166-1-alpha-2.php';

    public function testTheListIsWellFormed(): void
    {
        $codes = Iso3166::all();

        $this->assertCount(249, $codes);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $code);
        }

        $sorted = $codes;
        sort($sorted, \SORT_STRING);
        $this->assertSame($sorted, $codes, 'sorted');
        $this->assertSame(array_values(array_unique($codes)), $codes, 'unique');
    }

    /**
     * The list holds exactly the officially assigned codes (IG 2.3, 4.2.2, Ctry: ISO
     * 3166-1), checked against an independent source - the country list of symfony/intl
     * (CLDR data, a dev dependency) - so a mistyped, missing or extra code shows up instead
     * of the list being compared with itself.
     */
    public function testTheListMatchesAnIndependentSource(): void
    {
        $codes = Countries::getCountryCodes();
        sort($codes, \SORT_STRING);

        $this->assertSame($codes, Iso3166::all());
    }

    public function testTheHeaderNamesSourceAndDate(): void
    {
        $header = (string) file_get_contents(self::FILE);

        $this->assertStringContainsString('IANA time zone database 2026f', $header);
        $this->assertStringContainsString('iso3166.tab', $header);
        $this->assertStringContainsString('2026-12-12', $header);
        $this->assertStringContainsString('ISO/TC 46 N1127 (2024-02-29)', $header);
    }
}
