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

namespace jonasarts\SwissQrBill\Internal;

use jonasarts\SwissQrBill\Validation\Charset;
use jonasarts\SwissQrBill\Validation\Validator;

/**
 * The characters of a value that break the payload's lines or lie outside the QR-bill
 * character set, found in time linear in the value's length.
 *
 * Characters are counted as mb_str_split($value, 1) yields them, valid characters and
 * invalid sequences alike - an invalid sequence is one character, outside the set (IG 2.3,
 * 4.1.1: the data "must be UTF-8 encoded"). Checking one character after the other in PHP
 * took about a second per megabyte, so a form field of a few megabytes held a worker for
 * seconds before its length was checked. The value is split into chunks of {@see CHUNK}
 * characters, which ends every chunk on a character boundary, and each chunk is searched
 * with PCRE; a chunk that is not valid UTF-8 has each invalid sequence replaced by a blank
 * first and counted apart. Should an expression fail, the chunk is checked character by
 * character (fail-closed: the result is the same, only slower).
 *
 * @internal
 */
final class CharacterScan
{
    /**
     * The permitted code points as inclusive ranges, in the order IG 2.3, 4.1.1 lists
     * them; {@see Charset} documents the set.
     */
    public const array RANGES = [
        [0x0020, 0x007E], // Basic Latin
        [0x00A0, 0x00FF], // Latin-1 Supplement
        [0x0100, 0x017F], // Latin Extended-A
        [0x0218, 0x021B], // Ș ș Ț ț - S and T with comma below
        [0x20AC, 0x20AC], // € - euro sign
    ];

    /**
     * The characters reported as line breaks rather than as outside the set: CR and LF
     * separate the payload's elements (IG 2.3, 4.1.4), TAB is outside the set as well
     * (4.1.1) and goes with them ({@see Validator::field()}).
     */
    public const array LINE_BREAKS = ["\r", "\n", "\t"];

    /** Characters per chunk. */
    private const int CHUNK = 4096;

    /**
     * One well-formed UTF-8 character (Unicode 15, Table 3-7: no overlong form, no
     * surrogate, nothing above U+10FFFF) - the characters mb_check_encoding() accepts.
     */
    private const string WELL_FORMED = '/\A(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})\z/';

    private function __construct()
    {
    }

    /**
     * The first line break, the first character outside the set and the number of such
     * characters; positions count from 1.
     *
     * @return array{lineBreak: int|null, outside: array{int, string}|null, outsideCount: int}
     */
    public static function scan(string $value): array
    {
        $lineBreak = null;
        $outside = null;
        $outsideCount = 0;
        $offset = 0;

        foreach (mb_str_split($value, self::CHUNK, 'UTF-8') as $chunk) {
            [$chunkLineBreak, $chunkOutside, $chunkCount, $length] = self::chunk($chunk) ?? self::byCharacter($chunk);

            if (null === $lineBreak && null !== $chunkLineBreak) {
                $lineBreak = $offset + $chunkLineBreak + 1;
            }

            if (null === $outside && null !== $chunkOutside) {
                $outside = [$offset + $chunkOutside[0] + 1, $chunkOutside[1]];
            }

            $outsideCount += $chunkCount;
            $offset += $length;
        }

        return ['lineBreak' => $lineBreak, 'outside' => $outside, 'outsideCount' => $outsideCount];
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
     * One chunk searched with PCRE, or null if an expression failed. Indexes count
     * from 0.
     *
     * @return array{int|null, array{int, string}|null, int, int}|null
     */
    private static function chunk(string $chunk): ?array
    {
        $invalid = [];
        if (!mb_check_encoding($chunk, 'UTF-8')) {
            $characters = mb_str_split($chunk, 1, 'UTF-8');
            $matches = preg_grep(self::WELL_FORMED, $characters, \PREG_GREP_INVERT);
            if (false === $matches) {
                return null;
            }

            $invalid = array_intersect_key($characters, $matches);

            // a blank keeps the count of characters and is in the set
            $chunk = implode('', array_replace($characters, array_fill_keys(array_keys($invalid), ' ')));
        }

        $outsidePattern = '/[^'.self::characterClass().']/u';
        $count = preg_match_all($outsidePattern, $chunk);
        $first = preg_match($outsidePattern, $chunk, $outsideMatch, \PREG_OFFSET_CAPTURE);
        $breaks = preg_match('/[\r\n\t]/', $chunk, $breakMatch, \PREG_OFFSET_CAPTURE);
        if (in_array(false, [$count, $first, $breaks], true)) {
            return null;
        }

        $outside = 1 === $first ? [mb_strlen(substr($chunk, 0, $outsideMatch[0][1]), 'UTF-8'), $outsideMatch[0][0]] : null;
        $firstInvalid = array_key_first($invalid);
        if (null !== $firstInvalid && (null === $outside || $firstInvalid < $outside[0])) {
            $outside = [$firstInvalid, $invalid[$firstInvalid]];
        }

        return [
            1 === $breaks ? mb_strlen(substr($chunk, 0, $breakMatch[0][1]), 'UTF-8') : null,
            $outside,
            $count + count($invalid),
            mb_strlen($chunk, 'UTF-8'),
        ];
    }

    /**
     * One chunk checked character by character - the fallback should an expression fail.
     *
     * @return array{int|null, array{int, string}|null, int, int}
     */
    private static function byCharacter(string $chunk): array
    {
        $lineBreak = null;
        $outside = null;
        $count = 0;
        $characters = mb_str_split($chunk, 1, 'UTF-8');

        foreach ($characters as $index => $character) {
            if (in_array($character, self::LINE_BREAKS, true)) {
                $lineBreak ??= $index;
            } elseif (!mb_check_encoding($character, 'UTF-8') || !self::isAllowed(mb_ord($character, 'UTF-8'))) {
                $outside ??= [$index, $character];
                ++$count;
            }
        }

        return [$lineBreak, $outside, $count, count($characters)];
    }

    /**
     * {@see RANGES} and the line breaks as the body of a PCRE character class: what the
     * search for characters outside the set skips.
     */
    private static function characterClass(): string
    {
        $class = '\r\n\t';
        foreach (self::RANGES as [$first, $last]) {
            $class .= sprintf('\x{%X}-\x{%X}', $first, $last);
        }

        return $class;
    }
}
