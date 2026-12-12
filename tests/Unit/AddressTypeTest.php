<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Tests\Unit;

use jonasarts\SwissQrBill\AddressType;
use PHPUnit\Framework\TestCase;

/**
 * The address type codes (Implementation Guidelines 2.3, 4.2.2, element AdrTp).
 *
 * Moved from tcpdf2-bundle 8.5.1 (EnumTest::testEsrModeValues); its tryFrom('X') check is
 * widened into the sweep below.
 */
final class AddressTypeTest extends TestCase
{
    public function testAddressTypeValues(): void
    {
        $this->assertSame('S', AddressType::STRUCTURED->value);
        $this->assertSame('K', AddressType::COMBINED->value);
        $this->assertSame(AddressType::STRUCTURED, AddressType::from('S'));
    }

    /**
     * Swept over every single byte: only "S" and "K" are address type codes, "X" (the
     * bundle's example of an unknown code) and lower case included.
     */
    public function testNoOtherCodeIsAnAddressType(): void
    {
        $codes = [];

        for ($byte = 0; $byte <= 0xFF; ++$byte) {
            if (null !== AddressType::tryFrom(\chr($byte))) {
                $codes[] = \chr($byte);
            }
        }

        $this->assertSame(['K', 'S'], $codes);
        $this->assertNotContains('X', $codes);
    }
}
