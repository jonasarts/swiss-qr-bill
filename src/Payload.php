<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;

/**
 * The Swiss Payments Code (SPC) payload encoded into the QR code.
 *
 * A fixed sequence of 34 lines (Implementation Guidelines 2.3, 4.2.2). Everything the
 * standard does not use is still written as an empty line - the positions carry the
 * meaning, so none of them may be omitted.
 *
 * The two address types differ only in what goes into the four address lines of each
 * party, which {@see Party::payloadLines()} resolves. The payload is plain text and is
 * never HTML-escaped.
 */
final class Payload
{
    /**
     * Number of lines in a complete payload - a cheap guard against a field going missing.
     */
    public const LINE_COUNT = 34;

    /**
     * The largest amount a QR-bill carries, in centimes: 999 999 999.99 CHF
     * (Implementation Guidelines 2.3, 4.2.2, element `Amt`).
     */
    public const MAX_AMOUNT = 99_999_999_999;

    /**
     * The only currency accepted so far. The Implementation Guidelines 2.3, 4.2.2, element
     * `Ccy`, permit CHF and EUR; EUR is deferred to FR-CUR, and the currency is already a
     * parameter so that there is one place to open it (prerequisite QB, README §7).
     */
    public const CURRENCY = 'CHF';

    /**
     * Fields of the "ultimate creditor" block, unused but positionally required
     * (Implementation Guidelines 2.3, 4.2.2, `UltmtCdtr`).
     */
    private const ULTIMATE_CREDITOR_LINES = 7;

    /**
     * Lines of one party: the address type, then name, four address lines and country
     * (Implementation Guidelines 2.3, 4.2.2, `AdrTp` to `Ctry`).
     */
    private const PARTY_LINES = 7;

    /**
     * Blank lines closing the payload after the "EPD" trailer: the billing information
     * and the two alternative procedures (Implementation Guidelines 2.3, 4.2.2,
     * `StrdBkgInf`, `AltPmt`), which the library does not fill.
     */
    private const TRAILING_LINES = 3;

    private function __construct()
    {
    }

    /**
     * The payload as `tcpdf2-bundle` 8.5.1 wrote it: values as given, the debtor's address
     * type and country written even for an unnamed debtor. Nothing but the amount and the
     * currency is checked - use {@see QrBill::create()} in {@see Mode::STRICT} for a
     * payload the strict checks have passed.
     *
     * The combined address type K raises a silenced E_USER_DEPRECATED (deprecated since
     * 1.0, removed in 2.0).
     *
     * @param int|null $amount in centimes; null or 0 for an open bill
     *
     * @throws InvalidArgumentException if the amount is out of range or the currency is not CHF
     */
    public static function build(
        AddressType $addressType,
        string $iban,
        Party $recipient,
        Party $sender,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        string $currency = self::CURRENCY,
    ): string {
        self::assertAmount($amount);
        self::assertCurrency($currency);

        if (AddressType::COMBINED === $addressType) {
            Deprecation::trigger(Deprecation::COMBINED_ADDRESS);
        }

        return self::encode($addressType, $iban, $recipient, $sender, $amount, $reference, $subject, $currency);
    }

    /**
     * Write the 34 lines, without any check or deprecation notice - for
     * {@see QrBill::qrPayload()}, whose bill was checked when it was created.
     *
     * A null debtor writes the ultimate debtor's group as seven empty lines: an optional
     * data group that is not used is not delivered (IG 2.3, 4.2.2, `UltmtDbtr`, its
     * elements "D"; 4.1.5), whereas an address type or a country alone would mark it as
     * used without the name it then requires.
     *
     * @internal
     *
     * @param int|null $amount in centimes; null or 0 for an open bill
     */
    public static function encode(
        AddressType $addressType,
        string $iban,
        Party $recipient,
        ?Party $sender,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        string $currency,
    ): string {
        $referenceType = ReferenceType::detect($reference);

        $lines = [
            'SPC',                                                  // QRType
            '0200',                                                 // Version
            '1',                                                    // Coding type (UTF-8)
            $iban,                                                  // IBAN / QR-IBAN
            $addressType->value,                                    // Creditor address type
            ...$recipient->payloadLines($addressType),
            ...array_fill(0, self::ULTIMATE_CREDITOR_LINES, ''),
            self::amount($amount),
            $currency,
            ...($sender instanceof Party
                ? [$addressType->value, ...$sender->payloadLines($addressType)]              // no debtor (4.1.5)
                : array_fill(0, self::PARTY_LINES, '')),
            $referenceType->value,
            // "The element must not be filled in for the reference type NON"
            // (Implementation Guidelines 2.3, 4.2.2, element Ref)
            $referenceType->hasReference() ? ReferenceType::normalize($reference) : '',
            $subject ?? '',
            'EPD',                                                  // End payment data
            ...array_fill(0, self::TRAILING_LINES, ''),
        ];

        return implode("\n", $lines);
    }

    /**
     * Reject an amount the QR-bill cannot carry.
     *
     * Implementation Guidelines 2.3, 4.2.2, element `Amt`: 0.01 to 999 999 999.99, or no
     * amount at all. A negative one used to be encoded as such ("-1.00") while the payment
     * part showed an empty amount field, a too large one as it was. Zero keeps its meaning
     * of "no amount".
     *
     * Every entry point calls this before it builds anything.
     *
     * @internal
     *
     * @param int|null $amount in centimes
     *
     * @throws InvalidArgumentException if the amount is negative or above {@see MAX_AMOUNT}
     */
    public static function assertAmount(?int $amount): void
    {
        if (null !== $amount && $amount < 0) {
            throw new InvalidArgumentException(sprintf('The QR-bill amount must not be negative, got %d centimes.', $amount));
        }

        if (null !== $amount && $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException(sprintf('The QR-bill amount must not exceed %s, got %d centimes.', self::amount(self::MAX_AMOUNT), $amount));
        }
    }

    /**
     * Reject any currency but CHF.
     *
     * Implementation Guidelines 2.3, 4.2.2, element `Ccy`, permit "CHF" and "EUR"; the
     * library accepts CHF only until FR-CUR opens EUR (prerequisite QB, README §7). The
     * code is compared exactly, as it is encoded.
     *
     * @internal
     *
     * @throws InvalidArgumentException if the currency is not {@see CURRENCY}
     */
    public static function assertCurrency(string $currency): void
    {
        if (self::CURRENCY !== $currency) {
            throw new InvalidArgumentException(sprintf('The QR-bill currency must be "%s", got "%s".', self::CURRENCY, $currency));
        }
    }

    /**
     * The amount in francs, or an empty line for an open bill.
     */
    private static function amount(?int $amount): string
    {
        return $amount ? sprintf('%0.2f', $amount / 100) : '';
    }
}
