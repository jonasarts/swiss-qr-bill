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

use jonasarts\SwissQrBill\Internal\CharacterScan;
use jonasarts\SwissQrBill\Validation\Charset;
use jonasarts\SwissQrBill\Validation\Field;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The search for line breaks and characters outside the set (IG 2.3, 4.1.1; 4.1.4) gives
 * what checking one character after the other gives - written out here as the oracle -
 * and takes time linear in the value's length.
 */
final class CharacterScanTest extends TestCase
{
    /**
     * Characters the random values are built from: permitted ones of one to three bytes,
     * the line breaks, characters outside the set, and invalid sequences - a lone lead
     * byte, a continuation byte, overlong forms, a surrogate, a truncated emoji.
     */
    private const array ALPHABET = [
        'a', 'Z', ' ', 'ê', 'Ș', '€', "\r", "\n", "\t", "\0", "\x7F", "\u{0085}", "\u{2028}", "\u{202E}", 'Ж', '😀',
        "\xC3", "\x80", "\xFF", "\xC0\x8A", "\xE0\x80\x8A", "\xED\xA0\x80", "\xF0\x9F", "\xF4\x90\x80\x80",
    ];

    /**
     * 20 000 random values of up to 40 characters (fixed seed), and values that put a
     * line break, a character outside the set or an invalid sequence on every position
     * around the chunk boundary at 4096 characters.
     */
    public function testTheScanEqualsTheCharacterByCharacterCheck(): void
    {
        $randomizer = new Randomizer(new Mt19937(20261214));

        for ($i = 0; $i < 20_000; ++$i) {
            $value = '';
            for ($length = $randomizer->getInt(0, 40); $length > 0; --$length) {
                $value .= self::ALPHABET[$randomizer->getInt(0, \count(self::ALPHABET) - 1)];
            }

            $this->assertSame($this->oracle($value), CharacterScan::scan($value), bin2hex($value));
        }

        foreach (["\n", 'Ж', "\xC3", "\xF0\x9F", '😀'] as $character) {
            for ($position = 4090; $position <= 4100; ++$position) {
                $value = str_repeat('a', $position).$character.str_repeat('é', 5).$character;
                $this->assertSame($this->oracle($value), CharacterScan::scan($value), bin2hex($character).' at '.$position);
            }
        }
    }

    /**
     * Should the expressions fail, every chunk is checked character by character, with
     * the same result (fail-closed).
     */
    public function testTheResultHoldsWhenTheExpressionsFail(): void
    {
        $values = ["ab\ncd\xC3e😀f", str_repeat("Ж\xFFa", 3000).str_repeat("x\t", 3000), 'Robert Schneider AG'];
        $jit = (string) ini_get('pcre.jit');
        $backtrackLimit = (string) ini_get('pcre.backtrack_limit');

        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '0');
            $this->assertFalse(preg_match_all('/[^a]/u', 'ab'), 'the PCRE limits make the expressions fail');

            $results = array_map(CharacterScan::scan(...), $values);
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $backtrackLimit);
        }

        $this->assertSame(array_map($this->oracle(...), $values), $results);
    }

    /**
     * A value of 8 MB is checked in well under a second; checking one character after
     * the other took about 8 seconds. The bound is loose, so a slow runner does not
     * fail it, and still far below the old time.
     */
    public function testAValueOfMegabytesIsCheckedQuickly(): void
    {
        foreach (['permitted' => str_repeat('a', 8_000_000), 'not UTF-8' => str_repeat("\xFF", 8_000_000), 'mixed' => str_repeat("ab\xC3c\n😀", 1_000_000)] as $label => $value) {
            $start = hrtime(true);
            $violations = Validator::field(Field::MESSAGE, $value);
            $isValid = Charset::isValid($value);
            $seconds = (hrtime(true) - $start) / 1e9;

            $this->assertContains(Violation::TOO_LONG, array_map(static fn (Violation $violation): string => $violation->code, $violations), $label);
            $this->assertSame('permitted' === $label, $isValid, $label);
            $this->assertLessThan(2.0, $seconds, $label);
        }
    }

    /**
     * The check of one character after the other, as the rules state it.
     *
     * @return array{lineBreak: int|null, outside: array{int, string}|null, outsideCount: int}
     */
    private function oracle(string $value): array
    {
        $lineBreak = null;
        $outside = null;
        $count = 0;

        foreach (mb_str_split($value, 1, 'UTF-8') as $index => $character) {
            if (\in_array($character, ["\r", "\n", "\t"], true)) {
                $lineBreak ??= $index + 1;

                continue;
            }

            $codePoint = mb_check_encoding($character, 'UTF-8') ? mb_ord($character, 'UTF-8') : false;
            $permitted = false !== $codePoint && (($codePoint >= 0x20 && $codePoint <= 0x7E) || ($codePoint >= 0xA0 && $codePoint <= 0x17F) || ($codePoint >= 0x218 && $codePoint <= 0x21B) || 0x20AC === $codePoint);
            if (!$permitted) {
                $outside ??= [$index + 1, $character];
                ++$count;
            }
        }

        return ['lineBreak' => $lineBreak, 'outside' => $outside, 'outsideCount' => $count];
    }
}
