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

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\CountryCode;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use jonasarts\SwissQrBill\Validation\Field;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\TestCase;

/**
 * An entered value that a message or a violation's detail quotes - currency, country
 * code, reference, account - is shortened and escaped there: a line break in it cannot
 * forge a log entry, a value of megabytes does not become a message of megabytes.
 *
 * The expected quoting is written out here, independent of the library's helper: a
 * character of the QR-bill character set (IG 2.3, 4.1.1) as it is, any other as
 * `\u{XXXX}`, each byte that is not valid UTF-8 as `\xXX`, the backslash doubled; at most
 * 40 characters, "..." after a longer value.
 */
final class QuotedInputTest extends TestCase
{
    private const string IBAN = 'CH4431999123000889012';

    /**
     * Swept over U+0000-U+024F, the line and paragraph separators, bidirectional and
     * zero-width controls, an emoji, the single bytes 0x80-0xFF and the overlong and
     * surrogate forms of UTF-8 - each between "A" and "B", through every entry point that
     * quotes a value.
     */
    public function testEveryQuotedValueIsEscaped(): void
    {
        foreach ($this->hostileCharacters() as $character) {
            $label = bin2hex($character);

            foreach ($this->messages('A'.$character.'B') as $entryPoint => [$message, $quotedValue]) {
                $this->assertStringContainsString('"'.$this->expectedQuote($quotedValue).'"', $message, $entryPoint.' '.$label);
                $this->assertTrue(mb_check_encoding($message, 'UTF-8'), $entryPoint.' '.$label);
                $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F\x{0080}-\x{009F}\x{2028}\x{2029}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', $message, $entryPoint.' '.$label);
            }
        }
    }

    public function testALongValueIsCutAfterFortyCharacters(): void
    {
        foreach ([str_repeat('A', 40), str_repeat('A', 41), str_repeat('A', 5_000_000), str_repeat('€', 41), str_repeat("\xFF", 41)] as $value) {
            foreach ($this->messages($value) as $entryPoint => [$message, $quotedValue]) {
                $quote = $this->expectedQuote($quotedValue);
                $this->assertStringContainsString('"'.$quote.'"', $message, $entryPoint);
                $this->assertSame(mb_strlen($quotedValue) > 40, str_ends_with($quote, '...'), $entryPoint);
                $this->assertLessThan(1000, \strlen($message), $entryPoint);
            }
        }
    }

    public function testTheEscapesCannotBeForged(): void
    {
        foreach ($this->messages('A\u{000A}B') as $entryPoint => [$message]) {
            $this->assertStringContainsString('A\\\u{000A}B', $message, $entryPoint);
        }
    }

    /**
     * The message of each entry point that quotes the value, with the value it quotes:
     * a reference is quoted after its blanks are removed, as it is checked.
     *
     * @return array<string, array{string, string}>
     */
    private function messages(string $value): array
    {
        $messages = [
            'Payload::assertCurrency()' => [$this->thrown(static fn () => Payload::assertCurrency($value)), $value],
            'CountryCode' => [$this->thrown(static fn () => new CountryCode($value)), $value],
            'Validator::field(COUNTRY)' => [$this->detail(Validator::field(Field::COUNTRY, $value), Violation::COUNTRY), $value],
        ];

        $cases = [
            'currency' => [self::IBAN, null, $value, $value],
            'QR reference' => [self::IBAN, $value, 'CHF', ReferenceType::normalize($value)],
            'Creditor Reference' => ['CH5800791123000889012', 'RF'.$value, 'CHF', ReferenceType::normalize('RF'.$value)],
            'account' => [$value, null, 'CHF', $value],
        ];
        $creditor = Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel');

        foreach ($cases as $label => [$iban, $reference, $currency, $quotedValue]) {
            $violations = Validator::bill(AddressType::STRUCTURED, $creditor, new Party(''), $iban, $iban, 100, $reference, null, $currency);
            $messages['Validator::bill() '.$label] = [implode(' | ', array_map(static fn (Violation $violation): string => $violation->detail, $violations)), $quotedValue];

            try {
                QrBill::create(AddressType::STRUCTURED, $creditor, new Party(''), $iban, $iban, 100, $reference, null, Mode::STRICT, $currency);
                $this->fail('strict mode accepted '.$label);
            } catch (InvalidQrBillException $e) {
                // the message joins the violations with line breaks of its own
                $messages['QrBill::create() '.$label] = [str_replace("\n", ' | ', $e->getMessage()), $quotedValue];
            }
        }

        return $messages;
    }

    /**
     * @param callable(): mixed $call
     */
    private function thrown(callable $call): string
    {
        try {
            $call();
        } catch (InvalidArgumentException $invalidArgumentException) {
            return $invalidArgumentException->getMessage();
        }

        $this->fail('nothing was thrown');
    }

    /**
     * @param list<Violation> $violations
     */
    private function detail(array $violations, string $code): string
    {
        foreach ($violations as $violation) {
            if ($code === $violation->code) {
                return $violation->detail;
            }
        }

        $this->fail('no violation '.$code);
    }

    /**
     * @return list<string>
     */
    private function hostileCharacters(): array
    {
        $characters = array_map(static fn (int $codePoint): string => mb_chr($codePoint, 'UTF-8'), [
            ...range(0x0000, 0x024F),
            0x2028, 0x2029, 0x200B, 0x200E, 0x200F, 0x202A, 0x202E, 0x2066, 0x2069, 0xFEFF, 0x20AC, 0x1F600,
        ]);

        return [
            ...$characters,
            ...array_map(\chr(...), range(0x80, 0xFF)),
            "\xC0\x8A", "\xE0\x80\x8A", "\xED\xA0\x80", "\xF4\x90\x80\x80",
        ];
    }

    /**
     * The quoting of a value, written out from the rule (see the class comment).
     */
    private function expectedQuote(string $value): string
    {
        $characters = mb_str_split($value, 1, 'UTF-8');
        $quote = implode('', array_map($this->expectedEscape(...), \array_slice($characters, 0, 40)));

        return \count($characters) > 40 ? $quote.'...' : $quote;
    }

    /**
     * The quoting of one character.
     */
    private function expectedEscape(string $character): string
    {
        if ('\\' === $character) {
            return '\\\\';
        }

        if (!mb_check_encoding($character, 'UTF-8')) {
            return implode('', array_map(static fn (string $byte): string => sprintf('\x%02X', \ord($byte)), str_split($character)));
        }

        $codePoint = mb_ord($character, 'UTF-8');
        $permitted = ($codePoint >= 0x20 && $codePoint <= 0x7E) || ($codePoint >= 0xA0 && $codePoint <= 0x17F) || ($codePoint >= 0x218 && $codePoint <= 0x21B) || 0x20AC === $codePoint;

        return $permitted ? $character : sprintf('\u{%04X}', $codePoint);
    }
}
