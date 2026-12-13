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

namespace jonasarts\SwissQrBill\Party;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;

/**
 * The country of a party's address: two letters, upper-cased.
 *
 * Implementation Guidelines 2.3, 4.2.2, element `Ctry`: the two-character country code
 * according to ISO 3166-1. Only the form is checked - two ASCII letters - not whether the
 * code is assigned; this is the check `tcpdf2-bundle` 8.5.1 applies in its `Address` DTO.
 */
final readonly class CountryCode
{
    /** The code, upper-cased: "ch" becomes "CH". */
    public string $value;

    /**
     * @throws InvalidArgumentException if the code is not two ASCII letters
     */
    public function __construct(string $code)
    {
        if (2 !== strlen($code) || !ctype_alpha($code)) {
            throw new InvalidArgumentException(sprintf('Country code "%s" is not ISO-3166 alpha-2', $code));
        }

        $this->value = strtoupper($code);
    }
}
