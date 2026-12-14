# Upgrade to 2.0

`swiss-qr-bill` 2.0 changes no rule and no payload: for the same input it builds the same
bytes, print forms and violations as 1.0.1. It moves the classes into sub-namespaces,
renames one exception and raises the PHP floor. Coming from the internal classes of
`tcpdf2-bundle`, read [UPGRADE-1.0.md](UPGRADE-1.0.md) first.

## PHP 8.3

The library needs PHP 8.3 or newer (PHP 8.2 reaches its end of life on 31 December 2026).
On PHP 8.2, Composer keeps installing 1.x.

## Classes in sub-namespaces

Replace the `use` statements; class names, methods and arguments are unchanged.

| 1.x | 2.0 |
|---|---|
| `jonasarts\SwissQrBill\QrBill` | unchanged |
| `jonasarts\SwissQrBill\Mode` | unchanged |
| `jonasarts\SwissQrBill\Payload` | unchanged |
| `jonasarts\SwissQrBill\Format` | unchanged |
| `jonasarts\SwissQrBill\QrReference` | `jonasarts\SwissQrBill\Reference\QrReference` |
| `jonasarts\SwissQrBill\CreditorReference` | `jonasarts\SwissQrBill\Reference\CreditorReference` |
| `jonasarts\SwissQrBill\ReferenceType` | `jonasarts\SwissQrBill\Reference\ReferenceType` |
| `jonasarts\SwissQrBill\Iban` | `jonasarts\SwissQrBill\Account\Iban` |
| `jonasarts\SwissQrBill\AccountRule` | `jonasarts\SwissQrBill\Account\AccountRule` |
| `jonasarts\SwissQrBill\Party` | `jonasarts\SwissQrBill\Party\Party` |
| `jonasarts\SwissQrBill\AddressType` | `jonasarts\SwissQrBill\Party\AddressType` |
| `jonasarts\SwissQrBill\CountryCode` | `jonasarts\SwissQrBill\Party\CountryCode` |
| `jonasarts\SwissQrBill\Validator` | `jonasarts\SwissQrBill\Validation\Validator` |
| `jonasarts\SwissQrBill\Violation` | `jonasarts\SwissQrBill\Validation\Violation` |
| `jonasarts\SwissQrBill\Notice` | `jonasarts\SwissQrBill\Validation\Notice` |
| `jonasarts\SwissQrBill\Field` | `jonasarts\SwissQrBill\Validation\Field` |
| `jonasarts\SwissQrBill\Charset` | `jonasarts\SwissQrBill\Validation\Charset` |
| `jonasarts\SwissQrBill\Text` | `jonasarts\SwissQrBill\Validation\Text` |
| `jonasarts\SwissQrBill\Exception\InvalidQrBill` | `jonasarts\SwissQrBill\Exception\InvalidQrBillException` |

`Checksum`, `Iso3166` and `Deprecation` were internal in 1.x and are now in
`jonasarts\SwissQrBill\Internal\`. Code outside the library must not use them; see the
replacements below.

## Exception renamed

`Exception\InvalidQrBill` is now `Exception\InvalidQrBillException`, like every other
exception of the jonasarts packages. As in 1.x it extends the SPL
`\InvalidArgumentException` - not `Exception\InvalidArgumentException`, which is final - and
implements `Exception\SwissQrBillException`; a `catch` of either of these two keeps working.
A `catch (Exception\InvalidArgumentException)` does not catch it.

## Typed class constants

The class constants are typed now (`public const int LENGTH = 27;`). Reading them is
unchanged; every class is `final`, so nothing can redeclare them.

## Replacements for internal API

| 1.x (internal) | 2.0 (public) |
|---|---|
| `Checksum::mod10Recursive($digits)` | `Reference\QrReference::checkDigit($digits)` |
| `Payload::assertAmount($amount)` (marked `@internal`) | the same method, now public API |
| `Payload::assertCurrency($currency)` (marked `@internal`) | the same method, now public API |

## Lenient mode: removal postponed to 3.0

1.x announced that `Mode::LENIENT`, `Party::truncated()` and the address type K
(`AddressType::COMBINED`, `Party::combined()`) would be removed in 2.0. They stay in
2.0, still deprecated, and are removed in 3.0, so that `tcpdf2-bundle` 8.x can move to
2.0 before its own 9.0 removes the lenient mode. The deprecation notices now say
"removed in 3.0"; `Mode::LENIENT` is still the default of `QrBill::create()`. New code
passes `Mode::STRICT`.
