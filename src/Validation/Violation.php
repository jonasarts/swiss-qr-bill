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

namespace jonasarts\SwissQrBill\Validation;

/**
 * One breach of a QR-bill rule, reported instead of thrown so that a caller can collect
 * and show every breach at once (prerequisite QB, E-QB4: field, code, position).
 *
 * The code is stable and meant for programs - to map a breach to a form field or a
 * translated message; the detail is an English explanation for people. The codes are
 * the constants of this class.
 */
final readonly class Violation
{
    /** A character outside the permitted set, or invalid UTF-8 (IG 2.3, 4.1.1). */
    public const string CHARSET = 'charset';

    /** CR, LF or TAB inside a value - it would break the payload's lines (IG 2.3, 4.1.4). */
    public const string LINE_BREAK = 'line_break';

    /** Longer than the element permits, in characters (IG 2.3, 4.2.2). */
    public const string TOO_LONG = 'too_long';

    /** A mandatory or dependent element left empty (IG 2.3, 4.2.2, 4.1.5, 4.3.1). */
    public const string REQUIRED = 'required';

    /** The combined address type K, removed by IG 2.3, 4.2.2 (E-QB3, FR-DOC BR-21). */
    public const string ADDRESS_TYPE = 'address_type';

    /** Not an assigned ISO 3166-1 alpha-2 code (IG 2.3, 4.2.2, `Ctry`). */
    public const string COUNTRY = 'country';

    /** Zero, negative or above 999 999 999.99 (IG 2.3, 4.2.2, `Amt`). */
    public const string AMOUNT = 'amount';

    /** Neither CHF nor EUR (IG 2.3, 4.2.2, `Ccy`). */
    public const string CURRENCY = 'currency';

    /** An invalid QR or Creditor Reference, NON with a value, or a QR reference in EUR (IG 2.3, 4.2.2, `Ref`; IG 2.4, 2.12.1). */
    public const string REFERENCE = 'reference';

    /** An invalid IBAN, or the wrong account for the reference type (IG 2.3, 4.2.2, `IBAN`, `Tp`). */
    public const string ACCOUNT = 'account';

    public function __construct(
        /** What the breach is about, e.g. "account" or "debtor.city". */
        public string $field,
        /** The stable code of the rule broken, e.g. "account". */
        public string $code,
        /** What is wrong, in English. */
        public string $detail,
        /** The 1-based position of the first offending character, in characters; null if the breach has no position. */
        public ?int $position = null,
    ) {
    }
}
