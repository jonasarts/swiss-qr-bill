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
 * Clean-up of entered text before it is stored and checked (OQ-QB1: normalise, then
 * check at data entry - FR-CON BR-2a, FR-MDM FR-9j).
 *
 * The strict mode never calls this itself: it reports and changes nothing (E-QB4). The
 * application calls it when the data is entered, so what is stored is what is checked.
 */
final class Text
{
    private function __construct()
    {
    }

    /**
     * Replace CR, LF and TAB by a blank, collapse runs of blanks into one and trim blanks
     * at both ends.
     *
     * CR and LF separate the payload's lines (IG 2.3, 4.1.4) and, like TAB, are outside
     * the character set (4.1.1); blank-filling is not permitted (4.1.3). Nothing else is
     * touched - a character outside the set stays for the check to report. Working on
     * single ASCII bytes keeps every UTF-8 sequence intact, even an invalid one.
     */
    public static function normalize(string $value): string
    {
        $value = str_replace(["\r", "\n", "\t"], ' ', $value);

        return trim(preg_replace('/ {2,}/', ' ', $value) ?? $value, ' ');
    }
}
