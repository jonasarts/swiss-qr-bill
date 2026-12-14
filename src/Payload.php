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

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Internal\Deprecation;
use jonasarts\SwissQrBill\Internal\Excerpt;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use jonasarts\SwissQrBill\Validation\Charset;
use jonasarts\SwissQrBill\Validation\Validator;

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
     * Number of lines in a complete payload. No value can add one: {@see line()} writes a
     * line break inside a value as a blank.
     */
    public const int LINE_COUNT = 34;

    /**
     * The largest amount a QR-bill carries, in centimes: 999 999 999.99 CHF or EUR
     * (Implementation Guidelines 2.3, 4.2.2, element `Amt`).
     */
    public const int MAX_AMOUNT = 99_999_999_999;

    /**
     * The default currency.
     */
    public const string CURRENCY = 'CHF';

    /**
     * The currencies a QR-bill may carry (Implementation Guidelines 2.3 and 2.4, 4.2.2,
     * element `Ccy`: "Only CHF and EUR are permitted."). EUR only with a Creditor Reference
     * or without reference (IG 2.4, "Change control"), see {@see Validator::bill()}.
     */
    public const array CURRENCIES = ['CHF', 'EUR'];

    /**
     * Fields of the "ultimate creditor" block, unused but positionally required
     * (Implementation Guidelines 2.3, 4.2.2, `UltmtCdtr`).
     */
    private const int ULTIMATE_CREDITOR_LINES = 7;

    /**
     * Lines of one party: the address type, then name, four address lines and country
     * (Implementation Guidelines 2.3, 4.2.2, `AdrTp` to `Ctry`).
     */
    private const int PARTY_LINES = 7;

    /**
     * Blank lines closing the payload after the "EPD" trailer: the billing information
     * and the two alternative procedures (Implementation Guidelines 2.3, 4.2.2,
     * `StrdBkgInf`, `AltPmt`), which the library does not fill.
     */
    private const int TRAILING_LINES = 3;

    private function __construct()
    {
    }

    /**
     * The payload as `tcpdf2-bundle` 8.5.1 wrote it: values as given, the debtor's address
     * type and country written even for an unnamed debtor. Nothing but the amount and the
     * currency is checked - use {@see QrBill::create()} in {@see Mode::STRICT} for a
     * payload the strict checks have passed. Only control characters are not written as
     * given, see {@see line()}.
     *
     * The combined address type K raises a silenced E_USER_DEPRECATED (deprecated since
     * 1.0, removed in 3.0).
     *
     * @param int|null $amount in centimes; null or 0 for an open bill
     *
     * @throws InvalidArgumentException if the amount is out of range or the currency is neither CHF nor EUR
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

        return implode("\n", array_map(self::line(...), $lines));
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
     * Reject any currency but CHF and EUR.
     *
     * Implementation Guidelines 2.3, 4.2.2, element `Ccy`: "Only CHF and EUR are
     * permitted." The code is compared exactly, as it is encoded.
     *
     * @throws InvalidArgumentException if the currency is not one of {@see CURRENCIES}
     */
    public static function assertCurrency(string $currency): void
    {
        if (!in_array($currency, self::CURRENCIES, true)) {
            throw new InvalidArgumentException(sprintf('The QR-bill currency must be "CHF" or "EUR", got "%s".', Excerpt::of($currency)));
        }
    }

    /**
     * The amount in francs with a full stop and two decimals ("1997.00"), or an empty line
     * for an open bill (Implementation Guidelines 2.3, 4.2.2, element `Amt`).
     *
     * Computed in whole centimes: `sprintf('%f')` follows LC_NUMERIC and wrote "1997,00"
     * under a German or French locale.
     */
    private static function amount(?int $amount): string
    {
        if (null === $amount || 0 === $amount) {
            return '';
        }

        return intdiv($amount, 100).'.'.sprintf('%02d', $amount % 100);
    }

    /**
     * One value as a payload line: each run of control characters - C0, DEL, C1 and the
     * Unicode line and paragraph separators - is written as one blank.
     *
     * The lines are separated by CR+LF or LF and each element is identified by its position
     * (Implementation Guidelines 2.3, 4.1.4; 4.2.2), and control characters are outside the
     * permitted character set (4.1.1). A line break inside a value would shift every element
     * after it - a creditor name could move the amount, a debtor name replace the
     * reference. The strict mode rejects such values, so its payload is never changed here.
     *
     * A value that is not valid UTF-8 (4.1.1: the data "must be UTF-8 encoded") first has
     * each invalid sequence written as "?" ({@see scrub()}). Filtering its bytes instead
     * left its C1 characters and Unicode line separators as they were, and an overlong
     * line feed too - a decoder that splits at Unicode line breaks or accepts overlong
     * forms would have seen the elements shifted.
     *
     * Should the expression fail, every control character is still replaced, one by one
     * (fail-closed).
     */
    private static function line(string $value): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = self::scrub($value);
        }

        return preg_replace('/[\x00-\x1F\x7F\x{80}-\x{9F}\x{2028}\x{2029}]+/u', ' ', $value)
            ?? str_replace(self::controlCharacters(), ' ', $value);
    }

    /**
     * The value with each invalid sequence - each unit of {@see Charset::characters()}
     * that is not valid UTF-8 - written as "?", so the result is valid UTF-8 (IG 2.3,
     * 4.1.1). "?" is Basic Latin, within the permitted character set, and independent of
     * the mbstring.substitute_character setting that mb_scrub() would follow.
     */
    private static function scrub(string $value): string
    {
        $scrubbed = '';
        foreach (Charset::characters($value) as $character) {
            $scrubbed .= mb_check_encoding($character, 'UTF-8') ? $character : '?';
        }

        return $scrubbed;
    }

    /**
     * The characters {@see line()} removes: C0, DEL, C1 and the Unicode line and paragraph
     * separators (IG 2.3, 4.1.1; 4.1.4).
     *
     * @return list<string>
     */
    private static function controlCharacters(): array
    {
        return array_map(
            static fn (int $codePoint): string => mb_chr($codePoint, 'UTF-8'),
            [...range(0x00, 0x1F), 0x7F, ...range(0x80, 0x9F), 0x2028, 0x2029],
        );
    }
}
