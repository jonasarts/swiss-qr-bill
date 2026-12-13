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

namespace jonasarts\SwissQrBill;

use jonasarts\SwissQrBill\Account\Iban;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Internal\Deprecation;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Reference\CreditorReference;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use jonasarts\SwissQrBill\Validation\Validator;

/**
 * A QR-bill with every value already brought into the form the payload and the printed
 * payment part need: account selected, IBAN and reference grouped into blocks, amount
 * formatted - and, in the deprecated lenient mode only, the message trimmed and cut to
 * length (the strict mode rejects instead, E-QB4).
 *
 * Normalising once, up front, keeps every consumer's renderer free of string handling.
 */
final readonly class QrBill
{
    /**
     * Limit of the unstructured message (Implementation Guidelines 2.3, 4.2.2, `Ustrd`:
     * maximum 140 characters).
     */
    private const int MAX_SUBJECT = 140;

    /**
     * The trim marker, Basic Latin and therefore within the permitted character set
     * (Implementation Guidelines 2.3, 4.1.1).
     */
    private const string ELLIPSIS = '...';

    private function __construct(
        public AddressType $addressType,
        public Party $recipient,
        public Party $sender,
        /** The account actually printed and encoded - QR-IBAN or plain IBAN. */
        public string $iban,
        /** The same account in groups of four, as printed. */
        public string $ibanFormatted,
        public string $reference,
        /** The reference grouped as printed; empty without a reference. */
        public string $referenceFormatted,
        public ReferenceType $referenceType,
        public string $subject,
        public ?int $amount,
        /** The amount as printed next to the currency; "0.00" for an open bill. */
        public string $amountPrinted,
        public string $currency,
        public Mode $mode,
    ) {
    }

    /**
     * Build a bill in one of two modes (E-QB4).
     *
     * {@see Mode::STRICT}: {@see Validator::bill()} checks every argument; any breach
     * throws {@see InvalidQrBillException} with the full list, otherwise the values are taken as
     * given - only the whitespace of the reference and the IBAN is removed and the IBAN
     * and a Creditor Reference are upper-cased, the forms in which both are encoded
     * (IG 2.3, 4.2.2, `IBAN`, `Ref`; ISO 11649). An
     * empty debtor ({@see Party::isEmpty()}) is encoded as an empty group.
     *
     * {@see Mode::LENIENT} (deprecated, the default until 3.0): the behaviour of
     * `tcpdf2-bundle` 8.5.1 - the message is trimmed and cut to 140 characters, nothing
     * else is checked but the amount range and the currency.
     *
     * @param int|null $amount   in centimes; null for an open bill (lenient also 0)
     * @param string   $currency "CHF" or "EUR" (Implementation Guidelines 2.3, 4.2.2, `Ccy`); a
     *                           QR reference only with CHF (IG 2.4, 2.12.1; strict mode)
     *
     * @throws InvalidQrBillException   in strict mode, if any rule is broken
     * @throws InvalidArgumentException in lenient mode, if the amount is out of range or the currency is neither CHF nor EUR
     */
    public static function create(
        AddressType $addressType,
        Party $recipient,
        Party $sender,
        string $qrIban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        Mode $mode = Mode::LENIENT,
        string $currency = Payload::CURRENCY,
    ): self {
        if (Mode::STRICT === $mode) {
            return self::strict($addressType, $recipient, $sender, $qrIban, $iban, $amount, $reference, $subject, $currency);
        }

        Deprecation::trigger(Deprecation::LENIENT_MODE);
        if (AddressType::COMBINED === $addressType) {
            Deprecation::trigger(Deprecation::COMBINED_ADDRESS);
        }

        Payload::assertAmount($amount);
        Payload::assertCurrency($currency);

        $reference = ReferenceType::normalize($reference);
        $referenceType = ReferenceType::detect($reference);

        // only the QR reference is settled through the QR-IBAN (Implementation
        // Guidelines 2.3, 4.2.2, element Tp)
        $account = $referenceType->usesQrIban() ? $qrIban : $iban;

        return new self(
            $addressType,
            $recipient,
            $sender,
            $account,
            implode(' ', str_split($account, 4)),
            $reference,
            // the QR reference no longer carries the banking customer identification (no bic)
            $referenceType->hasReference()
                ? Format::blocks($reference, $referenceType->printBlockSize(), $referenceType->printAlignsFromRight())
                : '',
            $referenceType,
            // lenient mode (E-QB4): an over-long message is cut and marked
            mb_strimwidth(trim($subject ?? ''), 0, self::MAX_SUBJECT, self::ELLIPSIS, 'UTF-8'),
            $amount,
            self::printedAmount($amount),
            $currency,
            $mode,
        );
    }

    /**
     * Whether a reference is printed and encoded.
     */
    public function hasReference(): bool
    {
        return $this->referenceType->hasReference();
    }

    /**
     * Whether additional information is printed. Only an empty one is left out: "0" is
     * encoded, so it is printed too.
     */
    public function hasSubject(): bool
    {
        return '' !== $this->subject;
    }

    /**
     * Whether an amount is printed. An open bill gets a corner-marked field instead.
     */
    public function hasAmount(): bool
    {
        return $this->amount > 0;
    }

    /**
     * The SPC payload encoded into the QR code.
     */
    public function qrPayload(): string
    {
        return Payload::encode(
            $this->addressType,
            $this->iban,
            $this->recipient,
            // strict: no debtor, no debtor group (IG 2.3, 4.1.5); lenient: as the bundle wrote it
            Mode::STRICT === $this->mode && $this->sender->isEmpty() ? null : $this->sender,
            $this->amount,
            $this->reference,
            $this->subject,
            $this->currency,
        );
    }

    /**
     * The strict mode (E-QB4): check everything, change nothing.
     *
     * @throws InvalidQrBillException if any rule is broken
     */
    private static function strict(
        AddressType $addressType,
        Party $recipient,
        Party $sender,
        string $qrIban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        string $currency,
    ): self {
        $violations = Validator::bill($addressType, $recipient, $sender, $qrIban, $iban, $amount, $reference, $subject, $currency);
        if ([] !== $violations) {
            throw new InvalidQrBillException($violations);
        }

        $referenceType = ReferenceType::detect($reference);
        // the encoded form, without whitespace (IG 2.3, 4.2.2, Ref); a Creditor Reference
        // also upper-cased - ISO 11649 defines the prefix "RF" and compares the letters
        // regardless of case, as the check above did
        $reference = ReferenceType::SCOR === $referenceType
            ? CreditorReference::normalize($reference ?? '')
            : ReferenceType::normalize($reference);
        // the account the reference type needs, checked above (IG 2.3, 4.2.2, Tp)
        $account = Iban::fromString($referenceType->requiresQrIban() ? $qrIban : $iban)->toString();

        return new self(
            $addressType,
            $recipient,
            $sender,
            $account,
            implode(' ', str_split($account, 4)),
            $reference,
            $referenceType->hasReference()
                ? Format::blocks($reference, $referenceType->printBlockSize(), $referenceType->printAlignsFromRight())
                : '',
            $referenceType,
            $subject ?? '',
            $amount,
            self::printedAmount($amount),
            $currency,
            Mode::STRICT,
        );
    }

    /**
     * The amount as printed: a blank as the thousands separator, a full stop as the decimal
     * separator, two decimals - "1 590.00" (Implementation Guidelines 2.3, 3.5.3).
     *
     * Computed in whole centimes rather than through a float, so no amount the range allows
     * is rounded. An open bill prints no amount; "0.00" stands in for it.
     */
    private static function printedAmount(?int $amount): string
    {
        if (null === $amount || $amount <= 0) {
            return '0.00';
        }

        return number_format(intdiv($amount, 100), 0, '.', ' ').sprintf('.%02d', $amount % 100);
    }
}
