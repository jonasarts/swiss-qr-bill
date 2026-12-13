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
