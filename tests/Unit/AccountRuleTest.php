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

use jonasarts\SwissQrBill\Account\AccountRule;
use jonasarts\SwissQrBill\Account\Iban;
use jonasarts\SwissQrBill\Internal\Checksum;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * QRR needs a QR-IBAN; SCOR and NON need a plain IBAN (IG 2.3, 4.2.2, element `Tp`;
 * 2.12.2; FR-MDM BR-3, FR-9b).
 */
final class AccountRuleTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH9300762011623852957';

    /**
     * QRR requires a QR-IBAN, SCOR and NON do not (IG 2.3, 4.2.2, element Tp; 2.12.2).
     */
    public function testOnlyQrrRequiresAQrIban(): void
    {
        $this->assertTrue(ReferenceType::QRR->requiresQrIban());
        $this->assertFalse(ReferenceType::SCOR->requiresQrIban());
        $this->assertFalse(ReferenceType::NON->requiresQrIban());

        // the account selection of the lenient QrBill follows the same rule
        foreach (ReferenceType::cases() as $type) {
            $this->assertSame($type->requiresQrIban(), $type->usesQrIban(), $type->value);
        }
    }

    /**
     * @return iterable<string, array{string, ReferenceType, string|null}>
     */
    public static function combinationProvider(): iterable
    {
        yield 'QRR with QR-IBAN' => [self::QR_IBAN, ReferenceType::QRR, null];
        yield 'SCOR with IBAN' => [self::IBAN, ReferenceType::SCOR, null];
        yield 'NON with IBAN' => [self::IBAN, ReferenceType::NON, null];
        yield 'QRR with plain IBAN' => [self::IBAN, ReferenceType::QRR, 'Reference type QRR requires a QR-IBAN (QR-IID 30000-31999), CH93 0076 2011 6238 5295 7 is a plain IBAN'];
        yield 'SCOR with QR-IBAN' => [self::QR_IBAN, ReferenceType::SCOR, 'Reference type SCOR requires a plain IBAN, CH44 3199 9123 0008 8901 2 is a QR-IBAN'];
        yield 'NON with QR-IBAN' => [self::QR_IBAN, ReferenceType::NON, 'Reference type NON requires a plain IBAN, CH44 3199 9123 0008 8901 2 is a QR-IBAN'];
    }

    /**
     * Every combination of reference type and account kind: the three that fit pass, the
     * three that do not are reported with field "account", code "account" and a detail.
     */
    #[DataProvider('combinationProvider')]
    public function testCombinationOfReferenceTypeAndAccount(string $iban, ReferenceType $type, ?string $detail): void
    {
        $violation = AccountRule::check(Iban::fromString($iban), $type);

        if (null === $detail) {
            $this->assertNull($violation);

            return;
        }

        $this->assertInstanceOf(Violation::class, $violation);
        $this->assertSame('account', $violation->field);
        $this->assertSame('account', $violation->code);
        $this->assertSame($detail, $violation->detail);
        $this->assertSame(AccountRule::FIELD, $violation->field);
        $this->assertSame(AccountRule::CODE, $violation->code);
    }

    /**
     * FR-MDM FR-9 AK2: an account with IID 12345 is no QR-IBAN, so `referenceType = QRR`
     * without a QR-IBAN is reported.
     */
    public function testQrrWithIidOutsideTheQrRangeIsReported(): void
    {
        $account = Iban::fromString($this->withCheckDigits('12345000889012000'));

        $this->assertFalse($account->isQrIban());
        $this->assertInstanceOf(Violation::class, AccountRule::check($account, ReferenceType::QRR));
        $this->assertNull(AccountRule::check($account, ReferenceType::SCOR));
    }

    /**
     * The rule over the QR-IID boundaries (FR-MDM FR-9b), for every reference type:
     * 29999 and 32000 fit SCOR and NON, 30000 and 31999 fit QRR.
     */
    public function testRuleAtTheQrIidBoundaries(): void
    {
        foreach ([29999 => false, 30000 => true, 31999 => true, 32000 => false] as $iid => $qrIban) {
            $account = Iban::fromString($this->withCheckDigits($iid.'000889012000'));

            foreach (ReferenceType::cases() as $type) {
                $fits = $type->requiresQrIban() === $qrIban;
                $this->assertSame($fits, !AccountRule::check($account, $type) instanceof Violation, sprintf('IID %d, %s', $iid, $type->value));
            }
        }
    }

    /**
     * A CH IBAN of a BBAN with its check digits (ISO 13616; ISO 7064 MOD 97-10).
     */
    private function withCheckDigits(string $bban): string
    {
        return sprintf('CH%02d%s', 98 - Checksum::mod97($bban.'CH00'), $bban);
    }
}
