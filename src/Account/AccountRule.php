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

namespace jonasarts\SwissQrBill\Account;

use jonasarts\SwissQrBill\Reference\ReferenceType;
use jonasarts\SwissQrBill\Validation\Violation;

/**
 * The rule tying the account to the reference type: a QR reference is settled through a
 * QR-IBAN, a Creditor Reference or no reference through a plain IBAN.
 *
 * Implementation Guidelines 2.3, 4.2.2, element `Tp`: "Must contain the code QRR where a
 * QR-IBAN is used; where the IBAN is used, either the SCOR or NON code can be entered."
 * 2.12.2: "Use of the Creditor Reference (ISO 11649) presupposes that an IBAN has been
 * used. A QR-IBAN cannot be used." FR-MDM BR-3 and FR-9b: `QRR` ↔ `qrIban`,
 * `SCOR`/`NON` ↔ `iban`.
 */
final class AccountRule
{
    /** The field a breach of this rule is reported for. */
    public const string FIELD = 'account';

    /** The stable code of a breach of this rule. */
    public const string CODE = Violation::ACCOUNT;

    private function __construct()
    {
    }

    /**
     * The breach of the rule by this account and reference type, or null if they fit.
     */
    public static function check(Iban $account, ReferenceType $type): ?Violation
    {
        if ($type->requiresQrIban() === $account->isQrIban()) {
            return null;
        }

        // QRR only with a QR-IBAN; SCOR and NON only with a plain IBAN (IG 2.3, 4.2.2, Tp;
        // 2.12.2; FR-MDM FR-9b)
        return new Violation(
            self::FIELD,
            self::CODE,
            $type->requiresQrIban()
                ? sprintf('Reference type %s requires a QR-IBAN (QR-IID 30000-31999), %s is a plain IBAN', $type->value, $account->format())
                : sprintf('Reference type %s requires a plain IBAN, %s is a QR-IBAN', $type->value, $account->format()),
        );
    }
}
