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

/**
 * Print forms of QR-bill values.
 */
final class Format
{
    private function __construct()
    {
    }

    /**
     * A string in blocks of a certain size, separated by one blank.
     *
     * The default - blocks of five built up from the right - is the print form of the QR
     * reference; blocks of four from the left are the print form of the Creditor Reference
     * and the IBAN (Implementation Guidelines 2.3, 3.5.4).
     *
     * @param positive-int $blockSize
     */
    public static function blocks(string $string, int $blockSize = 5, bool $alignFromRight = true): string
    {
        // if requested, lets reverse the string
        if ($alignFromRight) {
            $string = strrev($string);
        }

        // chop it into blocks
        $string = trim(chunk_split($string, $blockSize, ' '));

        // re-reverse, if needed
        if ($alignFromRight) {
            $string = strrev($string);
        }

        return $string;
    }
}
