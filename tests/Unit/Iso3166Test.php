<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Tests\Unit;

use jonasarts\SwissQrBill\Iso3166;
use PHPUnit\Framework\TestCase;

/**
 * The static ISO 3166-1 alpha-2 list in resources/ (QB.5 §4.2 "country"): generated once,
 * with source and date in its header.
 */
final class Iso3166Test extends TestCase
{
    private const FILE = __DIR__.'/../../resources/iso-3166-1-alpha-2.php';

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

    public function testTheHeaderNamesSourceAndDate(): void
    {
        $header = (string) file_get_contents(self::FILE);

        $this->assertStringContainsString('IANA time zone database 2026f', $header);
        $this->assertStringContainsString('iso3166.tab', $header);
        $this->assertStringContainsString('2026-12-12', $header);
        $this->assertStringContainsString('ISO/TC 46 N1127 (2024-02-29)', $header);
    }
}
