# Lenient mode (deprecated)

Lenient mode is the behaviour of `tcpdf2-bundle` 8.5.1, bit for bit: it trims the
message and cuts it to 140 characters, writes `S` and `CH` for an empty debtor and
checks nothing but the amount range and the currency. It exists so that documents
already issued stay the same. The one exception, since 1.0.1: a control character such
as a line break or a tab is written as a blank, so no value can break a line of the
payload and shift the amount or the reference.

```php
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\QrBill;

$bill = QrBill::create(
    AddressType::STRUCTURED,
    Party::truncated('Robert Schneider AG', null, null, 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
    new Party(''),                                    // no debtor: "S" ... "CH" as before
    'CH4431999123000889012',
    'CH5800791123000889012',
    null,                                             // open amount
    '210000000003139471430009017',
    $legacySubject,                                   // over 140 characters: cut with "..."
    Mode::LENIENT,
);
```

## Deprecation

`Mode::LENIENT`, `Party::truncated()` and the address type K
(`AddressType::COMBINED`, `Party::combined()`) are deprecated since 1.0 and removed in
3.0 - use `Mode::STRICT`. (1.x announced the removal for 2.0; it was postponed, see
[UPGRADE-2.0.md](../UPGRADE-2.0.md).) Lenient mode is still the default of
`QrBill::create()`, so new code always passes `Mode::STRICT`.

Each use raises a silenced `E_USER_DEPRECATED` (Symfony convention): `QrBill::create()`
in lenient mode (also as the default) once, plus once for type K; `Party::truncated()`,
`Party::combined()` and `Payload::build()` with type K once per call. Lenient mode's
output is unchanged.

Users of the former `tcpdf2-bundle` classes find the mapping in
[UPGRADE-2.0.md](../UPGRADE-2.0.md#from-the-tcpdf2-bundle-internals).
