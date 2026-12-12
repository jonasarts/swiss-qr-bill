<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

/**
 * The deprecation notices of the lenient mode (E-QB4: deprecated with QB.5, removed in
 * 2.0, so the applications move to the strict mode).
 *
 * Each use of a deprecated API raises its notice once, silenced with "@" as Symfony does,
 * so it reaches a deprecation logger without turning into a visible warning - and without
 * a dependency on `symfony/deprecation-contracts`.
 *
 * @internal
 */
final class Deprecation
{
    public const LENIENT_MODE = 'Since jonasarts/swiss-qr-bill 1.0: Mode::LENIENT is deprecated and will be removed in 2.0, use Mode::STRICT.';

    public const TRUNCATED_PARTY = 'Since jonasarts/swiss-qr-bill 1.0: Party::truncated() is deprecated and will be removed in 2.0, use Mode::STRICT.';

    public const COMBINED_ADDRESS = 'Since jonasarts/swiss-qr-bill 1.0: the address type K (AddressType::COMBINED) is deprecated and will be removed in 2.0, use AddressType::STRUCTURED with Mode::STRICT.';

    private function __construct()
    {
    }

    public static function trigger(string $message): void
    {
        @trigger_error($message, \E_USER_DEPRECATED);
    }
}
