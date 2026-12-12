<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Tests\Unit;

use jonasarts\SwissQrBill\Charset;
use jonasarts\SwissQrBill\Field;
use jonasarts\SwissQrBill\Validator;
use jonasarts\SwissQrBill\Violation;
use PHPUnit\Framework\TestCase;

/**
 * The character set of the Swiss QR Code (Implementation Guidelines 2.3, 4.1.1; risk
 * "character set wrongly delimited", prerequisite QB, README §8: a sweep over every code
 * point, not single examples).
 */
final class CharsetTest extends TestCase
{
    /**
     * Number of permitted code points, counted from the IG 2.3, 4.1.1 list: Basic Latin
     * U+0020-U+007E (95), Latin-1 Supplement U+00A0-U+00FF (96), Latin Extended-A
     * U+0100-U+017F (128), Ș ș Ț ț (4), € (1).
     */
    private const PERMITTED_COUNT = 95 + 96 + 128 + 4 + 1;

    /**
     * Swept over U+0000-U+024F plus U+20AC (QB.5 §6), on all three levels: the code point,
     * the one-character string, and a field value with the character in the middle -
     * exactly the permitted set passes, everything else fails with "charset" at its
     * position (CR, LF and TAB as "line_break").
     */
    public function testExactlyThePermittedSetPassesTheSweep(): void
    {
        $permitted = 0;

        foreach ([...range(0x0000, 0x024F), 0x20AC] as $codePoint) {
            $expected = $this->isListedInTheGuidelines($codePoint);
            $character = mb_chr($codePoint, 'UTF-8');
            $label = sprintf('U+%04X', $codePoint);

            $this->assertSame($expected, Charset::isAllowed($codePoint), $label);
            $this->assertSame($expected, Charset::isValid($character), $label);

            $codes = array_map(static fn (Violation $violation): string => $violation->code, Validator::field(Field::NAME, 'ab'.$character.'cd'));
            $expectedCodes = match (true) {
                $expected => [],
                in_array($character, ["\r", "\n", "\t"], true) => [Violation::LINE_BREAK],
                default => [Violation::CHARSET],
            };
            $this->assertSame($expectedCodes, $codes, $label);

            if ($expected) {
                ++$permitted;
            } else {
                $this->assertSame(3, Validator::field(Field::NAME, 'ab'.$character.'cd')[0]->position, $label);
            }
        }

        $this->assertSame(self::PERMITTED_COUNT, $permitted);
    }

    /**
     * Beyond the swept window, nothing else in all of Unicode is permitted: the whole
     * code space holds exactly the listed code points.
     */
    public function testNoOtherCodePointInUnicodeIsPermitted(): void
    {
        $permitted = 0;
        for ($codePoint = 0; $codePoint <= 0x10FFFF; ++$codePoint) {
            if (Charset::isAllowed($codePoint)) {
                $this->assertTrue($this->isListedInTheGuidelines($codePoint), sprintf('U+%04X', $codePoint));
                ++$permitted;
            }
        }

        $this->assertSame(self::PERMITTED_COUNT, $permitted);
        $this->assertFalse(Charset::isAllowed(-1));
    }

    /**
     * The data must be UTF-8 (IG 2.3, 4.1.1). Every byte that cannot start a character on
     * its own, an overlong form and an encoded surrogate are rejected, even where the byte
     * value would be a permitted Latin-1 code point.
     */
    public function testInvalidUtf8IsRejected(): void
    {
        foreach (range(0x80, 0xFF) as $byte) {
            $this->assertFalse(Charset::isValid('a'.chr($byte).'b'), sprintf('byte 0x%02X', $byte));
            $this->assertSame(Violation::CHARSET, Validator::field(Field::CITY, 'a'.chr($byte))[0]->code, sprintf('byte 0x%02X', $byte));
        }

        $this->assertFalse(Charset::isValid("\xC0\xAF"), 'overlong "/"');
        $this->assertFalse(Charset::isValid("\xED\xA0\x80"), 'surrogate U+D800');
        $this->assertStringContainsString('invalid UTF-8', Validator::field(Field::CITY, "Z\xFCrich")[0]->detail);
    }

    public function testTheEmptyStringIsValid(): void
    {
        $this->assertTrue(Charset::isValid(''));
    }

    /**
     * The IG 2.3, 4.1.1 list, written out from the text rather than from the class.
     */
    private function isListedInTheGuidelines(int $codePoint): bool
    {
        return ($codePoint >= 0x20 && $codePoint <= 0x7E)
            || ($codePoint >= 0xA0 && $codePoint <= 0xFF)
            || ($codePoint >= 0x100 && $codePoint <= 0x17F)
            || in_array($codePoint, [0x218, 0x219, 0x21A, 0x21B, 0x20AC], true);
    }
}
