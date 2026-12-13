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

/**
 * The officially assigned ISO 3166-1 alpha-2 country codes, from the static list in
 * `resources/iso-3166-1-alpha-2.php` (source and date in its header).
 *
 * IG 2.3, 4.2.2, element `Ctry`: "Two-digit country code according to ISO 3166-1".
 *
 * @internal
 */
final class Iso3166
{
    /** @var array<string, true>|null the codes as keys, loaded once */
    private static ?array $codes = null;

    private function __construct()
    {
    }

    /**
     * Whether the value is an assigned code, exactly as encoded: two upper-case letters.
     */
    public static function isAssigned(string $code): bool
    {
        return isset(self::codes()[$code]);
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::codes());
    }

    /**
     * @return array<string, true>
     */
    private static function codes(): array
    {
        if (null === self::$codes) {
            /** @var list<string> $list */
            $list = require __DIR__.'/../../resources/iso-3166-1-alpha-2.php';
            self::$codes = array_fill_keys($list, true);
        }

        return self::$codes;
    }
}
