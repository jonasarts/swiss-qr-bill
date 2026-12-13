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

use jonasarts\SwissQrBill\Account\AccountRule;
use jonasarts\SwissQrBill\Account\Iban;
use jonasarts\SwissQrBill\Internal\Iso3166;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\CreditorReference;
use jonasarts\SwissQrBill\Reference\QrReference;
use jonasarts\SwissQrBill\Reference\ReferenceType;

/**
 * The strict checks of a QR-bill, side-effect free: every breach is returned as a
 * {@see Violation}, nothing is thrown and no value is changed (E-QB4).
 *
 * {@see QrBill::create()} in {@see Mode::STRICT} runs {@see bill()} and throws the list;
 * an application calls {@see field()} and {@see party()} at data entry, after
 * {@see Text::normalize()} (OQ-QB1: FR-CON BR-2a, FR-MDM FR-9j), and {@see bill()}
 * before it issues an invoice (FR-INV BR-15, FR-11 AK9).
 *
 * Every check runs to the end - a bill with three faults reports all three.
 */
final class Validator
{
    /**
     * The characters that would break the payload's lines: CR and LF separate the
     * elements (IG 2.3, 4.1.4); TAB is outside the set as well (4.1.1) and is reported
     * with them, as the same clean-up ({@see Text::normalize()}) removes all three.
     */
    private const array LINE_BREAKS = ["\r", "\n", "\t"];

    private function __construct()
    {
    }

    /**
     * The breaches of one entered value.
     *
     * Reported, in this order and each at most once: `required` (a mandatory field
     * empty or blank only - blank-filling is not permitted, IG 2.3, 4.1.3; nothing else
     * is checked then), `country` (country only), `line_break`, `charset` (with the
     * position of the first offending character) and `too_long`. The field of each
     * violation is the {@see Field} value.
     *
     * @return list<Violation>
     */
    public static function field(Field $field, string $value): array
    {
        if ($field->isRequired() && '' === trim($value, ' ')) {
            // IG 2.3, 4.2.2 (M/D), 4.3.1; FR-CON BR-2
            return [new Violation($field->value, Violation::REQUIRED, sprintf('The %s must be filled in.', self::label($field)))];
        }

        if (Field::COUNTRY === $field) {
            // IG 2.3, 4.2.2, Ctry: "Two-digit country code according to ISO 3166-1"
            return Iso3166::isAssigned($value)
                ? []
                : [new Violation($field->value, Violation::COUNTRY, sprintf('"%s" is not an ISO 3166-1 alpha-2 country code (two upper-case letters, officially assigned).', $value))];
        }

        $violations = [];
        $lineBreak = null;
        $outside = null;
        $outsideCount = 0;

        foreach (Charset::characters($value) as $index => $character) {
            if (in_array($character, self::LINE_BREAKS, true)) {
                $lineBreak ??= $index + 1;
            } elseif (!Charset::isAllowedCharacter($character)) {
                $outside ??= [$index + 1, $character];
                ++$outsideCount;
            }
        }

        if (null !== $lineBreak) {
            // IG 2.3, 4.1.4: CR/LF separate the elements; 4.1.1: TAB is not permitted
            $violations[] = new Violation($field->value, Violation::LINE_BREAK, sprintf('The %s contains a line break or tab at character %d.', self::label($field), $lineBreak), $lineBreak);
        }

        if (null !== $outside) {
            // IG 2.3, 4.1.1 Character set; 4.1.2, field definition "general"
            $violations[] = new Violation(
                $field->value,
                Violation::CHARSET,
                sprintf(
                    'The %s contains %s at character %d, outside the QR-bill character set%s.',
                    self::label($field),
                    self::describe($outside[1]),
                    $outside[0],
                    $outsideCount > 1 ? sprintf(' (%d such characters)', $outsideCount) : '',
                ),
                $outside[0],
            );
        }

        $maxLength = $field->maxLength();
        $length = mb_strlen($value, 'UTF-8');
        if (null !== $maxLength && $length > $maxLength) {
            // IG 2.3, 4.2.2: maximum lengths in characters
            $violations[] = new Violation($field->value, Violation::TOO_LONG, sprintf('The %s is %d characters long, at most %d are permitted.', self::label($field), $length, $maxLength), $maxLength + 1);
        }

        return $violations;
    }

    /**
     * The breaches of one party's structured address (type S): name, street, building
     * number, postal code, town and country, each checked by {@see field()}.
     *
     * A party that is checked counts as given: its name, postal code, town and country
     * are required. For an optional debtor, {@see bill()} checks only a debtor that
     * carries any data ({@see Party::isEmpty()}). The free-form lines of the combined
     * address type K are not checked - the strict mode rejects that type.
     *
     * @return list<Violation>
     */
    public static function party(Party $party): array
    {
        return [
            ...self::field(Field::NAME, $party->name),
            ...self::field(Field::STREET, $party->street),
            ...self::field(Field::BUILDING_NUMBER, $party->buildingNumber),
            ...self::field(Field::POSTAL_CODE, $party->postalCode),
            ...self::field(Field::CITY, $party->city),
            ...self::field(Field::COUNTRY, $party->countryCode),
        ];
    }

    /**
     * The breaches of a whole bill, with the arguments of {@see QrBill::create()}.
     *
     * Party fields are reported as "creditor.<field>" and "debtor.<field>"; the others
     * as "address_type", "amount", "currency", "reference", "account" and "message".
     *
     * @param int|null $amount in centimes; null for an open amount (0 is a breach here)
     *
     * @return list<Violation>
     */
    public static function bill(
        AddressType $addressType,
        Party $creditor,
        Party $debtor,
        string $qrIban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        string $currency = Payload::CURRENCY,
    ): array {
        $violations = [];

        if (AddressType::STRUCTURED !== $addressType) {
            // IG 2.3, 4.2.2, AdrTp: only "S"; removal of combined address fields (revision
            // history 2.3); E-QB3; FR-DOC BR-21
            $violations[] = new Violation('address_type', Violation::ADDRESS_TYPE, sprintf('The address type must be S (structured), got %s; the combined address type K is no longer permitted since 21 November 2025.', $addressType->value));
        }

        $violations = [
            ...$violations,
            ...self::prefixed('creditor', self::party($creditor)),
            // IG 2.3, 4.2.2, UltmtDbtr: optional data group; 4.1.5: once it is used, its
            // dependent elements must be filled
            ...($debtor->isEmpty() ? [] : self::prefixed('debtor', self::party($debtor))),
        ];

        $amountViolation = self::amount($amount);
        if ($amountViolation instanceof Violation) {
            $violations[] = $amountViolation;
        }

        if (!in_array($currency, Payload::CURRENCIES, true)) {
            // IG 2.3, 4.2.2, Ccy: "Only CHF and EUR are permitted."
            $violations[] = new Violation('currency', Violation::CURRENCY, sprintf('The currency must be "CHF" or "EUR", got "%s".', $currency));
        }

        $type = ReferenceType::detect($reference);
        $referenceViolation = self::reference($type, ReferenceType::normalize($reference), $currency);
        if ($referenceViolation instanceof Violation) {
            $violations[] = $referenceViolation;
        }

        $accountViolation = self::account($type, $type->requiresQrIban() ? $qrIban : $iban);
        if ($accountViolation instanceof Violation) {
            $violations[] = $accountViolation;
        }

        return [...$violations, ...self::field(Field::MESSAGE, $subject ?? '')];
    }

    /**
     * The hints about a bill that the IG allows but whose data may not all reach the
     * creditor ({@see Notice}) - never breaches, so the strict mode ignores them; the
     * application's UI decides whether to show them.
     *
     * Only bills in EUR get hints, as the IG 2.4 notes only for EUR that elements "will
     * not be forwarded" or that their transfer "is not guaranteed" once EUR is settled as
     * SEPA Credit Transfer (by November 2027 at the latest):
     *
     * - "debtor", `eur_debtor_address`: a debtor with an address (street, building number,
     *   postal code, town, or a free-form line of type K) - IG 2.4, 4.2.2 `UltmtDbtr`,
     *   5.1.4;
     * - "message", `eur_message_with_reference`: a message next to a structured reference
     *   (QRR or SCOR) - IG 2.4, 4.2.2 `Ustrd`, 4.3.3.
     *
     * Values are checked as given, like {@see bill()} does.
     *
     * @return list<Notice>
     */
    public static function notices(Party $debtor, ?string $reference, ?string $subject, string $currency = Payload::CURRENCY): array
    {
        if ('EUR' !== $currency) {
            return [];
        }

        $notices = [];

        $address = [$debtor->street, $debtor->buildingNumber, $debtor->postalCode, $debtor->city, $debtor->addressLine1, $debtor->addressLine2];
        if ([] !== array_filter($address, static fn (string $value): bool => '' !== $value)) {
            $notices[] = new Notice('debtor', Notice::EUR_DEBTOR_ADDRESS, "The address of the ultimate debtor will not be forwarded to the creditor's bank for payments in EUR (SEPA Credit Transfer by November 2027 at the latest).", 'IG 2.4, 4.2.2 UltmtDbtr; 5.1.4');
        }

        if (ReferenceType::detect($reference)->hasReference() && '' !== ($subject ?? '')) {
            $notices[] = new Notice('message', Notice::EUR_MESSAGE_WITH_REFERENCE, 'A message next to a structured reference is not always transferred to the creditor for payments in EUR (SEPA Credit Transfer by November 2027 at the latest).', 'IG 2.4, 4.2.2 Ustrd; 4.3.3');
        }

        return $notices;
    }

    /**
     * IG 2.3, 4.2.2, element `Amt`: "The amount must be between CHF/EUR 0.01 and
     * 999,999,999.99"; an empty element is an open amount. Zero is a breach in the
     * strict mode - null is the open amount.
     */
    private static function amount(?int $amount): ?Violation
    {
        return match (true) {
            null === $amount => null,
            0 === $amount => new Violation('amount', Violation::AMOUNT, 'The amount must be at least 0.01; use null for an open amount, not 0.'),
            $amount < 0 => new Violation('amount', Violation::AMOUNT, sprintf('The amount must not be negative, got %d centimes.', $amount)),
            $amount > Payload::MAX_AMOUNT => new Violation('amount', Violation::AMOUNT, sprintf('The amount must not exceed 999999999.99, got %d centimes.', $amount)),
            default => null,
        };
    }

    /**
     * IG 2.3, 4.2.2, element `Ref`: a QR reference of 27 digits with the Modulo 10
     * recursive check digit, a Creditor Reference of 5-25 characters with the MOD 97-10
     * check digits; "The element must not be filled in for the reference type NON.".
     *
     * The type is detected from the reference, so NON with a value is the reference "0",
     * which the lenient mode drops.
     *
     * IG 2.4, "Change control" (p. 4): "For invoicing in euros (EUR), only the combination
     * IBAN/SCOR reference and IBAN/unstructured message is possible." The QR reference
     * "can be used by the invoice issuer as a structured reference for invoicing in CHF"
     * (2.12.1; also 2.10, 4.2.2 `Ref`: "May only be used for invoices in CHF").
     *
     * Nothing else is rejected for EUR: that the ultimate debtor's address and a message
     * next to a structured reference may not reach the creditor once EUR runs as SEPA
     * Credit Transfer (by November 2027) is a note, not a prohibition (4.2.2 `UltmtDbtr`,
     * `Ustrd`; 4.3.3; 5.1.4).
     */
    private static function reference(ReferenceType $type, string $reference, string $currency): ?Violation
    {
        if (ReferenceType::QRR === $type && 'EUR' === $currency && QrReference::isValid($reference)) {
            return new Violation('reference', Violation::REFERENCE, 'A QR reference may only be used for invoices in CHF; use a Creditor Reference (SCOR) or none for EUR.');
        }

        return match ($type) {
            ReferenceType::NON => '' === $reference
                ? null
                : new Violation('reference', Violation::REFERENCE, sprintf('The reference type NON carries no reference, got "%s".', $reference)),
            ReferenceType::QRR => QrReference::isValid($reference)
                ? null
                : new Violation('reference', Violation::REFERENCE, sprintf('"%s" is not a valid QR reference (27 digits, Modulo 10 recursive check digit, not zeros only).', $reference)),
            ReferenceType::SCOR => CreditorReference::isValid($reference)
                ? null
                : new Violation('reference', Violation::REFERENCE, sprintf('"%s" is not a valid Creditor Reference (ISO 11649: RF, check digits, 5-25 characters).', $reference)),
        };
    }

    /**
     * The account the reference type selects must be a valid CH or LI IBAN (IG 2.3,
     * 4.2.2, element `IBAN`; FR-MDM FR-9a) and of the kind the reference type needs
     * (element `Tp`; FR-MDM FR-9b), see {@see AccountRule}.
     */
    private static function account(ReferenceType $type, string $account): ?Violation
    {
        if (!Iban::isValid($account)) {
            return new Violation(AccountRule::FIELD, Violation::ACCOUNT, sprintf('"%s" is not a valid CH or LI IBAN.', $account));
        }

        return AccountRule::check(Iban::fromString($account), $type);
    }

    /**
     * @param list<Violation> $violations
     *
     * @return list<Violation>
     */
    private static function prefixed(string $party, array $violations): array
    {
        return array_map(
            static fn (Violation $violation): Violation => new Violation($party.'.'.$violation->field, $violation->code, $violation->detail, $violation->position),
            $violations,
        );
    }

    private static function label(Field $field): string
    {
        return str_replace('_', ' ', $field->value);
    }

    /**
     * A character for the detail: its code point, or a note that it is not UTF-8.
     */
    private static function describe(string $character): string
    {
        $codePoint = mb_check_encoding($character, 'UTF-8') ? mb_ord($character, 'UTF-8') : false;

        return false === $codePoint ? 'an invalid UTF-8 sequence' : sprintf('U+%04X', $codePoint);
    }
}
