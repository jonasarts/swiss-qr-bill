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

/**
 * The characters a Swiss QR Code may contain.
 *
 * Implementation Guidelines 2.3, 4.1.1 "Character set": a subset of Unicode, UTF-8
 * encoded - Basic Latin (U+0020-U+007E), Latin-1 Supplement (U+00A0-U+00FF), Latin
 * Extended-A (U+0100-U+017F), plus Ș ș Ț ț (U+0218-U+021B) and € (U+20AC). Every
 * element with the field definition "general" is bound to it (4.1.2, Table 6). The
 * Implementation Guidelines 2.4, 4.1.1, keep the same set.
 *
 * Control characters are outside the set: CR and LF separate the payload's lines
 * (4.1.4), so one inside a value would shift every element after it.
 */
final class Charset
{
    /**
     * The permitted code points as inclusive ranges, in the order IG 2.3, 4.1.1 lists
     * them.
     */
    private const array RANGES = [
        [0x0020, 0x007E], // Basic Latin
        [0x00A0, 0x00FF], // Latin-1 Supplement
        [0x0100, 0x017F], // Latin Extended-A
        [0x0218, 0x021B], // Ș ș Ț ț - S and T with comma below
        [0x20AC, 0x20AC], // € - euro sign
    ];

    /**
     * Characters per chunk in {@see characters()}: a list of this many short strings is
     * all that is held at a time.
     */
    private const int CHUNK = 1024;

    private function __construct()
    {
    }

    /**
     * Whether one code point is in the permitted set (IG 2.3, 4.1.1).
     */
    public static function isAllowed(int $codePoint): bool
    {
        foreach (self::RANGES as [$first, $last]) {
            if ($codePoint >= $first && $codePoint <= $last) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a whole value is valid UTF-8 and made of permitted characters only
     * (IG 2.3, 4.1.1: "The message and the data in the Swiss QR Code must be UTF-8
     * encoded."). The empty string is valid.
     */
    public static function isValid(string $value): bool
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            return false;
        }

        foreach (self::characters($value) as $character) {
            if (!self::isAllowedCharacter($character)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The characters of a value one by one, with their index from 0 - the units
     * mb_str_split($value, 1) yields, valid characters and invalid sequences alike -
     * without building that list at once: one string per character takes about twenty
     * times the value's size, so a form field of a few megabytes exhausted the memory
     * limit before its length was checked. The value is split into chunks of
     * {@see CHUNK} characters first, which ends every chunk on a unit boundary.
     *
     * @internal
     *
     * @return iterable<int, string>
     */
    public static function characters(string $value): iterable
    {
        $index = 0;
        foreach (mb_str_split($value, self::CHUNK, 'UTF-8') as $chunk) {
            foreach (mb_str_split($chunk, 1, 'UTF-8') as $character) {
                yield $index++ => $character;
            }
        }
    }

    /**
     * Whether one character - one element of mb_str_split() - is valid UTF-8 and in the
     * permitted set.
     *
     * @internal
     */
    public static function isAllowedCharacter(string $character): bool
    {
        if (!mb_check_encoding($character, 'UTF-8')) {
            return false;
        }

        return self::isAllowed(mb_ord($character, 'UTF-8'));
    }
}
