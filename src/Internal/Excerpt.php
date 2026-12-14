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

/**
 * An entered value as it is quoted in an exception message or a violation's detail:
 * at most {@see LENGTH} characters, "..." after a value that is longer, and every
 * character outside the QR-bill character set (IG 2.3, 4.1.1) escaped.
 *
 * A message is read in logs and on screens. Quoting the value as given wrote its line
 * breaks into the log - a value could forge a log entry - and a value of megabytes into
 * the message. Escaped are: a character outside the set as `\u{XXXX}` (CR, LF, the
 * Unicode line separators, bidirectional controls), each byte of a sequence that is
 * not valid UTF-8 as `\xXX`, and the backslash as `\\`, so the escapes cannot be
 * forged. The result is valid UTF-8 and made of permitted characters only; HTML is not
 * escaped - that is the display's task.
 *
 * @internal
 */
final class Excerpt
{
    /** Characters of the value that are quoted at most. */
    public const int LENGTH = 40;

    /** The longest UTF-8 sequence, in bytes: what one character takes at most. */
    private const int MAX_BYTES = 4;

    private function __construct()
    {
    }

    public static function of(string $value): string
    {
        // Only the head is split: LENGTH characters take at most LENGTH * MAX_BYTES bytes,
        // and one more character tells whether the value goes on.
        $units = mb_str_split(substr($value, 0, (self::LENGTH + 1) * self::MAX_BYTES), 1, 'UTF-8');
        $shown = array_slice($units, 0, self::LENGTH);

        $excerpt = implode('', array_map(self::escape(...), $shown));

        return strlen(implode('', $shown)) < strlen($value) ? $excerpt.'...' : $excerpt;
    }

    private static function escape(string $unit): string
    {
        if ('\\' === $unit) {
            return '\\\\';
        }

        if (!mb_check_encoding($unit, 'UTF-8')) {
            return implode('', array_map(static fn (string $byte): string => sprintf('\x%02X', ord($byte)), str_split($unit)));
        }

        $codePoint = mb_ord($unit, 'UTF-8');

        return Charset::isAllowed($codePoint) ? $unit : sprintf('\u{%04X}', $codePoint);
    }
}
