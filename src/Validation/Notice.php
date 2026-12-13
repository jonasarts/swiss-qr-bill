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
 * A hint about a bill that is valid but may lose data on its way to the creditor - never
 * a breach. The strict mode does not throw for it; whether and how to show it is up to
 * the application's UI.
 *
 * Kept apart from {@see Violation} on purpose, so that an application treating every
 * violation as an error never blocks a valid bill.
 *
 * The code is stable and meant for programs, the detail is English for people, and the
 * norm names the passage of the Implementation Guidelines the hint rests on.
 */
final readonly class Notice
{
    /**
     * A bill in EUR with the ultimate debtor's address: "The address of the ultimate
     * debtor will not be forwarded to the creditor's bank for payments in EUR." (IG 2.4,
     * 4.2.2, `UltmtDbtr` `StrtNmOrAdrLine1`); "The transfer of the address is not
     * guaranteed for payments in EUR." (5.1.4, with footnote 4: EUR as SEPA Credit
     * Transfer by November 2027 at the latest).
     */
    public const string EUR_DEBTOR_ADDRESS = 'eur_debtor_address';

    /**
     * A bill in EUR with a message next to a structured reference: "Supplementary
     * information on the structured reference will not be forwarded to the creditor's bank
     * for payments in EUR." (IG 2.4, 4.2.2, `Ustrd`); "If used at the same time as the
     * structured reference, the transfer to the creditor in EUR is not always guaranteed"
     * (4.3.3, with footnote 3).
     */
    public const string EUR_MESSAGE_WITH_REFERENCE = 'eur_message_with_reference';

    public function __construct(
        /** What the hint is about, e.g. "debtor" or "message". */
        public string $field,
        /** The stable code, one of the constants of this class. */
        public string $code,
        /** What may happen, in English. */
        public string $detail,
        /** The passage of the Implementation Guidelines, e.g. "IG 2.4, 4.3.3". */
        public string $norm,
    ) {
    }
}
