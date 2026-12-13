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

use jonasarts\SwissQrBill\Internal\Deprecation;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\TestCase;

/**
 * The lenient mode is deprecated (E-QB4, QB.5 §4.5): Mode::LENIENT, Party::truncated()
 * and the address type K raise a silenced E_USER_DEPRECATED once per use; the strict mode
 * raises none.
 */
final class DeprecationTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    public function testTheLenientModeIsDeprecated(): void
    {
        $this->assertSame([Deprecation::LENIENT_MODE], $this->deprecations(static fn (): QrBill => self::bill(AddressType::STRUCTURED, Mode::LENIENT)));

        // also as the default, which is still the lenient mode
        $this->assertSame([Deprecation::LENIENT_MODE], $this->deprecations(static fn (): QrBill => QrBill::create(AddressType::STRUCTURED, self::party(), self::party(), self::QR_IBAN, self::IBAN, 100, null, null)));
    }

    public function testTheCombinedAddressTypeIsDeprecated(): void
    {
        $this->assertSame([Deprecation::LENIENT_MODE, Deprecation::COMBINED_ADDRESS], $this->deprecations(static fn (): QrBill => self::bill(AddressType::COMBINED, Mode::LENIENT)));
        $this->assertSame([Deprecation::COMBINED_ADDRESS], $this->deprecations(static fn (): Party => Party::combined('Robert Schneider AG', 'Rue du Lac 1268', '2501 Biel')));
        $this->assertSame([Deprecation::COMBINED_ADDRESS], $this->deprecations(static fn (): string => Payload::build(AddressType::COMBINED, self::IBAN, self::party(), self::party(), 100, null, null)));
        $this->assertSame([], $this->deprecations(static fn (): string => Payload::build(AddressType::STRUCTURED, self::IBAN, self::party(), self::party(), 100, null, null)));
    }

    public function testTruncatedIsDeprecated(): void
    {
        $this->assertSame([Deprecation::TRUNCATED_PARTY], $this->deprecations(static fn (): Party => Party::truncated('Robert Schneider AG', null, null, 'Rue du Lac', '1268', '2501', 'Biel', 'CH')));
    }

    /**
     * Once per use: a bill created in lenient mode raises nothing more when its payload is
     * written.
     */
    public function testEachUseRaisesOneNotice(): void
    {
        $bill = @self::bill(AddressType::COMBINED, Mode::LENIENT);

        $this->assertSame([], $this->deprecations(static fn (): string => $bill->qrPayload()));
    }

    public function testTheStrictModeRaisesNone(): void
    {
        $this->assertSame([], $this->deprecations(static fn (): string => self::bill(AddressType::STRUCTURED, Mode::STRICT)->qrPayload()));
    }

    /**
     * The notices name the version of removal and the replacement, and are silenced with
     * "@" (Symfony convention): E_USER_DEPRECATED is masked out while they are raised.
     */
    public function testTheNoticesAreSilencedAndNameTheReplacement(): void
    {
        foreach ([Deprecation::LENIENT_MODE, Deprecation::TRUNCATED_PARTY, Deprecation::COMBINED_ADDRESS] as $message) {
            $this->assertStringStartsWith('Since jonasarts/swiss-qr-bill 1.0: ', $message);
            $this->assertStringContainsString('removed in 3.0', $message);
            $this->assertStringContainsString('Mode::STRICT', $message);
        }

        // PHPUnit masks deprecations itself while a test runs; report everything, so only
        // the "@" can mask E_USER_DEPRECATED
        $masks = [];
        $level = error_reporting(\E_ALL);
        set_error_handler(static function () use (&$masks): bool {
            $masks[] = error_reporting() & \E_USER_DEPRECATED;

            return true;
        });

        try {
            Deprecation::trigger(Deprecation::LENIENT_MODE);
        } finally {
            restore_error_handler();
            error_reporting($level);
        }

        $this->assertSame([0], $masks);
    }

    /**
     * The E_USER_DEPRECATED messages raised while $call runs, silenced or not.
     *
     * @return list<string>
     */
    private function deprecations(callable $call): array
    {
        $messages = [];
        set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            if (\E_USER_DEPRECATED !== $level) {
                return false;
            }

            $messages[] = $message;

            return true;
        });

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }

    private static function bill(AddressType $addressType, Mode $mode): QrBill
    {
        return QrBill::create($addressType, self::party(), self::party(), self::QR_IBAN, self::IBAN, 100, '210000000003139471430009017', null, $mode);
    }

    private static function party(): Party
    {
        return new Party(name: 'Robert Schneider AG', addressLine1: 'Rue du Lac 1268', addressLine2: '2501 Biel', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
    }
}
