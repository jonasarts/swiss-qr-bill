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

use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\TestCase;

/**
 * No value can break a line of the payload, in any mode.
 *
 * The payload is a fixed sequence of lines separated by CR+LF or LF, and each element's
 * position carries its meaning (Implementation Guidelines 2.3, 4.1.4; 4.2.2); control
 * characters are outside the permitted character set (4.1.1). A line break in a value
 * used to shift every following element: a creditor name could move the amount encoded
 * in the QR code away from the printed one, a debtor name could replace the reference.
 *
 * The strict mode rejects such a value. The lenient mode and Payload::build(), which check
 * nothing else, write each run of control characters - C0, DEL, C1 and the Unicode line
 * and paragraph separators - as one blank, so the payload keeps its 34 lines.
 */
final class PayloadLineBreakTest extends TestCase
{
    private const string QR_IBAN = 'CH4431999123000889012';

    private const string IBAN = 'CH5800791123000889012';

    private const string QRR = '210000000003139471430009017';

    /**
     * Byte sequences that are not UTF-8: a byte that never occurs in UTF-8, a lead byte
     * without its continuation, an overlong line feed and an encoded surrogate.
     */
    private const array INVALID_UTF8 = [
        'byte FF' => "\xFF",
        'truncated sequence' => "\xE2\x80",
        'overlong line feed' => "\xC0\x8A",
        'surrogate' => "\xED\xA0\x80",
    ];

    /**
     * Every control character, in every value the payload carries, through both lenient
     * entry points: the payload keeps its 34 lines, no line carries a control character,
     * and the amount, the reference type and the reference stay at their positions.
     */
    public function testNoControlCharacterBreaksALineInTheLenientPayload(): void
    {
        $checked = 0;

        foreach ($this->controlCharacters() as $character) {
            foreach ($this->payloads($character) as $where => $payload) {
                $lines = explode("\n", $payload);
                $context = sprintf('U+%04X in %s', mb_ord($character, 'UTF-8'), $where);

                $this->assertCount(Payload::LINE_COUNT, $lines, $context);
                $this->assertSame([], preg_grep('/[\x00-\x1F\x7F\x{80}-\x{9F}\x{2028}\x{2029}]/u', $lines), $context);
                $this->assertSame(['1500.00', 'CHF'], \array_slice($lines, 18, 2), $context);
                $this->assertSame('EPD', $lines[30], $context);
                ++$checked;
            }
        }

        $this->assertSame(\count($this->controlCharacters()) * 38, $checked);
    }

    /**
     * The same sweep with a value that is also not valid UTF-8 (IG 2.3, 4.1.1: the data
     * must be UTF-8 encoded): a stray byte, a truncated sequence, an overlong line feed
     * and a surrogate next to each control character. Such a value used to keep its C1
     * characters and Unicode line separators, and the overlong line feed as it was - a
     * decoder that splits at Unicode line breaks or accepts overlong forms would see more
     * than 34 lines. Every invalid sequence is now written as "?", so the payload is valid
     * UTF-8 and the control characters are removed as in a valid value.
     */
    public function testNoControlCharacterBreaksALineWhenTheValueIsNotUtf8(): void
    {
        $checked = 0;

        foreach ($this->controlCharacters() as $character) {
            foreach (self::INVALID_UTF8 as $name => $invalid) {
                foreach ($this->payloads($character.$invalid) as $where => $payload) {
                    $context = sprintf('U+%04X and %s in %s', mb_ord($character, 'UTF-8'), $name, $where);
                    $this->assertTrue(mb_check_encoding($payload, 'UTF-8'), $context);

                    $lines = explode("\n", $payload);
                    $this->assertCount(Payload::LINE_COUNT, $lines, $context);
                    $this->assertSame([], preg_grep('/[\x00-\x1F\x7F\x{80}-\x{9F}\x{2028}\x{2029}]/u', $lines), $context);
                    $this->assertSame(['1500.00', 'CHF'], \array_slice($lines, 18, 2), $context);
                    $this->assertSame('EPD', $lines[30], $context);
                    ++$checked;
                }
            }
        }

        $this->assertSame(\count($this->controlCharacters()) * \count(self::INVALID_UTF8) * 38, $checked);
    }

    /**
     * An invalid sequence is written as "?", the valid characters around it are kept.
     */
    public function testAnInvalidSequenceIsWrittenAsAQuestionMark(): void
    {
        $creditor = Party::structured("M\xFFller\u{2028}AG", 'Rue du Lac', '1268', '2501', 'Biel');
        $lines = explode("\n", Payload::build(AddressType::STRUCTURED, self::IBAN, $creditor, $creditor, 150000, null, "Ord\xC0\x8Ar\u{0085}15 €"));

        $this->assertSame('M?ller AG', $lines[5]);
        $this->assertMatchesRegularExpression('/^Ord\?+r 15 €$/u', $lines[29]);
    }

    /**
     * Each run of control characters becomes one blank; the rest of the value is kept.
     */
    public function testARunOfControlCharactersIsWrittenAsOneBlank(): void
    {
        $creditor = Party::structured("Muster\r\nAG", "Rue\u{2028}du\tLac", '1268', '2501', 'Biel');
        $lines = explode("\n", Payload::build(AddressType::STRUCTURED, self::IBAN, $creditor, $creditor, 150000, null, "Order\x00 15"));

        $this->assertSame(['Muster AG', 'Rue du Lac'], \array_slice($lines, 5, 2));
        $this->assertSame('Order  15', $lines[29]);
    }

    /**
     * Should the regular expression fail - here forced through the PCRE limits - every
     * control character is still replaced, one by one: the payload keeps its 34 lines
     * (fail-closed). The value used to be written as it was.
     */
    public function testTheLinesHoldWhenTheExpressionFails(): void
    {
        $jit = (string) ini_get('pcre.jit');
        $backtrackLimit = (string) ini_get('pcre.backtrack_limit');
        $creditor = Party::structured("Muster\r\nAG\u{2028}", "Rue\u{0085}du Lac", '1268', '2501', 'Biel');

        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '0');
            $this->assertNull(preg_replace('/[\x00-\x1F]+/u', ' ', "a\nb"), 'the PCRE limits make the expression fail');

            $lines = explode("\n", Payload::build(AddressType::STRUCTURED, self::IBAN, $creditor, $creditor, 150000, null, "Order\n15"));
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $backtrackLimit);
        }

        $this->assertCount(Payload::LINE_COUNT, $lines);
        $this->assertSame(['Muster  AG ', 'Rue du Lac'], \array_slice($lines, 5, 2));
        $this->assertSame('Order 15', $lines[29]);
        $this->assertSame(['1500.00', 'CHF'], \array_slice($lines, 18, 2));
    }

    /**
     * The other side of the filter: every character of the QR-bill character set (IG 2.3,
     * 4.1.1, listed here from the guidelines) is written as it is - in a name, a street
     * and the message, through the strict mode and through Payload::build(). The strict
     * mode changes no value (E-QB4), so a filter that took a permitted character for a
     * control character would alter valid data unseen.
     */
    public function testEveryPermittedCharacterIsWrittenAsItIs(): void
    {
        $permitted = array_merge(range(0x20, 0x7E), range(0xA0, 0x17F), range(0x218, 0x21B), [0x20AC]);
        $this->assertCount(324, $permitted);

        foreach ($permitted as $codePoint) {
            $value = 'ab'.mb_chr($codePoint, 'UTF-8').'cd';
            $party = Party::structured($value, $value, '1268', '2501', 'Biel');
            $expected = [$value, $value];
            $label = sprintf('U+%04X', $codePoint);

            $strict = explode("\n", QrBill::create(AddressType::STRUCTURED, $party, $party, self::QR_IBAN, self::IBAN, 150000, self::QRR, $value, Mode::STRICT)->qrPayload());
            $built = explode("\n", Payload::build(AddressType::STRUCTURED, self::QR_IBAN, $party, $party, 150000, self::QRR, $value));

            foreach (['strict' => $strict, 'build' => $built] as $path => $lines) {
                $this->assertSame($expected, \array_slice($lines, 5, 2), $path.' creditor '.$label);
                $this->assertSame($expected, \array_slice($lines, 21, 2), $path.' debtor '.$label);
                $this->assertSame($value, $lines[29], $path.' message '.$label);
            }
        }
    }

    /**
     * The payloads to check: the control character in each value, through Payload::build()
     * and through QrBill::create() in the lenient mode, for both address types.
     *
     * @return iterable<string, string>
     */
    private function payloads(string $c): iterable
    {
        $values = ['name' => 'Robert Schneider AG', 'addressLine1' => 'Rue du Lac 1268', 'addressLine2' => '2501 Biel', 'street' => 'Rue du Lac', 'buildingNumber' => '1268', 'postalCode' => '2501', 'city' => 'Biel', 'countryCode' => 'CH'];
        $party = static fn (string $field): Party => new Party(...[...$values, $field => 'x'.$c.'y']);
        $plain = new Party(...$values);

        foreach (['name', 'street', 'buildingNumber', 'postalCode', 'city', 'countryCode', 'addressLine1', 'addressLine2'] as $field) {
            $type = str_starts_with($field, 'addressLine') ? AddressType::COMBINED : AddressType::STRUCTURED;
            foreach (['creditor' => [$party($field), $plain], 'debtor' => [$plain, $party($field)]] as $role => [$creditor, $debtor]) {
                yield "build, {$role}.{$field}" => @Payload::build($type, self::QR_IBAN, $creditor, $debtor, 150000, self::QRR, 'Order');
                yield "create, {$role}.{$field}" => @QrBill::create($type, $creditor, $debtor, self::QR_IBAN, self::IBAN, 150000, self::QRR, 'Order')->qrPayload();
            }
        }

        yield 'build, message' => Payload::build(AddressType::STRUCTURED, self::QR_IBAN, $plain, $plain, 150000, self::QRR, 'Or'.$c.'der');
        yield 'create, message' => @QrBill::create(AddressType::STRUCTURED, $plain, $plain, self::QR_IBAN, self::IBAN, 150000, self::QRR, 'Or'.$c.'der')->qrPayload();
        yield 'build, account' => Payload::build(AddressType::STRUCTURED, 'CH44'.$c.'31999123000889012', $plain, $plain, 150000, self::QRR, 'Order');
        yield 'create, account' => @QrBill::create(AddressType::STRUCTURED, $plain, $plain, 'CH44'.$c.'31999123000889012', self::IBAN, 150000, self::QRR, 'Order')->qrPayload();
        yield 'build, reference' => Payload::build(AddressType::STRUCTURED, self::QR_IBAN, $plain, $plain, 150000, '2100000000'.$c.'03139471430009017', 'Order');
        yield 'create, reference' => @QrBill::create(AddressType::STRUCTURED, $plain, $plain, self::QR_IBAN, self::IBAN, 150000, '2100000000'.$c.'03139471430009017', 'Order')->qrPayload();
    }

    /**
     * C0, DEL, C1 and the Unicode line and paragraph separators.
     *
     * @return list<string>
     */
    private function controlCharacters(): array
    {
        return array_map(
            static fn (int $code): string => mb_chr($code, 'UTF-8'),
            [...range(0x00, 0x1F), 0x7F, ...range(0x80, 0x9F), 0x2028, 0x2029],
        );
    }
}
