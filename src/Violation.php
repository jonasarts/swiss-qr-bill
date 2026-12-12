<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

/**
 * One breach of a QR-bill rule, reported instead of thrown so that a caller can collect
 * and show every breach at once (prerequisite QB, E-QB4).
 *
 * The code is stable and meant for programs - to map a breach to a form field or a
 * translated message; the detail is an English explanation for people.
 */
final readonly class Violation
{
    public function __construct(
        /** What the breach is about, e.g. "account". */
        public string $field,
        /** The stable code of the rule broken, e.g. "account". */
        public string $code,
        /** What is wrong, in English. */
        public string $detail,
    ) {
    }
}
