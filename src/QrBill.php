<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;

/**
 * A QR-bill with every value already brought into the form the payload and the printed
 * payment part need: account selected, IBAN and reference grouped into blocks, amount
 * formatted, texts trimmed and cut to length.
 *
 * Normalising once, up front, keeps every consumer's renderer free of string handling.
 */
final readonly class QrBill
{
    /**
     * Limit of the unstructured message (Implementation Guidelines 2.3, 4.2.2, `Ustrd`:
     * maximum 140 characters).
     */
    private const MAX_SUBJECT = 140;

    /**
     * The trim marker, Basic Latin and therefore within the permitted character set
     * (Implementation Guidelines 2.3, 4.1.1).
     */
    private const ELLIPSIS = '...';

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
     * @param int|null $amount   in centimes; null or 0 for an open bill
     * @param string   $currency only "CHF" so far (Implementation Guidelines 2.3, 4.2.2, `Ccy`;
     *                           prerequisite QB, README §7)
     *
     * @throws InvalidArgumentException if the amount is out of range or the currency is not CHF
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
        return Payload::build(
            $this->addressType,
            $this->iban,
            $this->recipient,
            $this->sender,
            $this->amount,
            $this->reference,
            $this->subject,
            $this->currency,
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
