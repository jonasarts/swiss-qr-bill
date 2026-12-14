# Upgrade to 2.0

There are two ways to `swiss-qr-bill` 2.0:

* [From the tcpdf2-bundle internals](#from-the-tcpdf2-bundle-internals): code that used
  the internal classes of `tcpdf2-bundle` 8.5.1 directly. It moves to 2.0 in one step;
  1.x is not needed in between.
* [From 1.x](#from-1x): code that already uses `swiss-qr-bill` 1.x.

2.0 needs PHP 8.3 or newer with the `mbstring` extension (PHP 8.2 reaches its end of life
on 31 December 2026). On PHP 8.2, Composer keeps installing 1.x.

## From the tcpdf2-bundle internals

`swiss-qr-bill` contains the engine-free QR-bill core of
[jonasarts/tcpdf2-bundle](https://github.com/jonasarts/tcpdf2-bundle) 8.5.1, under new
names and without the term "ESR". This section is for code that used the bundle's
internal classes from `src/TCPDF/{Esr,Enum,Dto,Utils}` directly. Code that only uses the
bundle's public PDF API needs nothing from here.

### Class mapping

All classes below are in `jonasarts\SwissQrBill\`.

| tcpdf2-bundle 8.5.1 | swiss-qr-bill 2.0 |
|---|---|
| `Enum\EsrMode::MODE_S` / `MODE_K` | `Party\AddressType::STRUCTURED` / `Party\AddressType::COMBINED` (K deprecated) |
| `Enum\ReferenceType` | `Reference\ReferenceType` (same cases `QRR`, `SCOR`, `NON`) |
| `Esr\EsrParty` | `Party\Party` |
| `Esr\EsrParty::truncated()` | `Party\Party::truncated()` (deprecated, lenient mode) |
| `Esr\EsrParty::fromAddress(Address)` | no equivalent. Build the party with `Party::structured()`, or with `Party::truncated()` for the lenient behaviour |
| `Dto\Address::structured()` / `combined()` | `Party\Party::structured()` / `Party::combined()` (K deprecated). They check and upper-case the country code like the DTO did |
| `Dto\Address` country check | `Party\CountryCode` |
| `Esr\EsrBill::create()` | `QrBill::create()` |
| `Esr\EsrBill::$mode` | `QrBill::$addressType`. `QrBill::$mode` is now the `Mode` (strict or lenient) |
| `Esr\QrPayload::build()` | `Payload::build()` |
| `Utils\BankingUtils::modulo10()` | `Reference\QrReference::checkDigit()`; to build or check a whole reference, `QrReference::generate()` / `QrReference::isValid()` |
| `Utils\BankingUtils::breakStringIntoBlocks()` | `Format::blocks()` |
| `Utils\BankingUtils::generateESRReferenceNumber($bic, $ref)` | `Reference\QrReference::generate($payload, $prefix = '')`, see below |
| `\InvalidArgumentException` | `Exception\InvalidArgumentException`. It extends the SPL class, so existing `catch` blocks still work. All exceptions implement `Exception\SwissQrBillException` |

The remaining bundle classes (`EsrBillRenderer`, `EsrLayout`, `EsrInfoBlock(s)`,
`Dto\EsrPayment`, `Dto\AddressBoxOptions`) draw the payment part. They stay in the
bundle, because this library renders nothing. Classes in `Internal\` (`Checksum`,
`Iso3166`, `Deprecation` and others) are not public API; code outside the library must
not use them.

### Same behaviour: lenient mode

`QrBill::create()` and `Payload::build()` in `Mode::LENIENT` (still the default) behave
like the bundle, bit for bit. They produce the same payload bytes, the same print forms
and the same exception messages for the same input. The one exception: a control
character in a value (a line break, a tab) is written as a blank. The bundle wrote it as
given, which broke the line structure of the payload and could shift the amount or the
reference. Two signature changes:

* `QrBill::create()` takes two more optional arguments, `Mode $mode = Mode::LENIENT`
  and `string $currency = 'CHF'`. `Payload::build()` takes `string $currency = 'CHF'`.
* The currency may be `CHF` or `EUR`. The bundle had `CHF` fixed.

Lenient mode, `Party::truncated()` and address type K are **deprecated** and are removed
in 3.0. Every use raises a silenced `E_USER_DEPRECATED` (Symfony convention). PHPUnit and
Symfony's deprecation handler report it, nothing else changes.

### Changed: QR reference generation

`BankingUtils::generateESRReferenceNumber(?string $bankingCustomerIdentification,
string $referenceNumber)` becomes `Reference\QrReference::generate(string $payload,
string $prefix = '')`:

* prefix and payload are left-padded together to 26 digits, then the Modulo 10
  recursive check digit is appended (FR-INV BR-15);
* the old rule "exactly six digits customer identification" is gone. The prefix may
  have any length, as long as prefix and payload together have at most 26 digits;
* a reference of zeros only is rejected. The old call `(null, '')`, which returned 27
  zeros, now throws `Exception\InvalidArgumentException`.

New: `QrReference::isValid()` and `normalize()`, `Reference\CreditorReference::generate()`,
`isValid()`, `normalize()` and `format()`, `Account\Iban` and `Account\AccountRule`. A
finished reference or IBAN can now be checked instead of taken on trust.

### Moving to strict mode

Pass `Mode::STRICT` to `QrBill::create()`. Strict mode checks every rule of the IG and
throws `Exception\InvalidQrBillException` with the list of every
`Validation\Violation`. For the same valid input it gives the same payload as lenient
mode, except:

| Input | Lenient (bundle behaviour) | Strict |
|---|---|---|
| message over 140 characters | cut to 140 with "..." | `too_long` |
| any other field too long, characters outside the set | encoded as given (cut only through `Party::truncated()`) | `too_long`, `charset` |
| line breaks, tabs and other control characters | written as a blank | `line_break`, `charset` |
| empty debtor | writes `S` and `CH` in the debtor group | writes the group as seven empty lines (IG 2.3, 4.1.5) |
| amount `0` | open amount | `amount`. Use `null` for an open amount |
| address type K | encoded | `address_type` |
| invalid reference, IBAN or account for the reference type | encoded as given | `reference`, `account` |
| QR reference in EUR | encoded | `reference` (IG 2.4, 2.12.1) |
| IBAN with whitespace or in lower case | encoded as given | encoded without whitespace, upper-cased |

Strict mode changes no data. Clean the values when they are entered: call
`Validation\Text::normalize()` (CR/LF/TAB to a blank, blanks collapsed and trimmed) and
check each field with `Validation\Validator::field()`.

## From 1.x

2.0 changes no rule and no payload: for the same input it builds the same bytes, print
forms and violations as 1.0.1. It moves the classes into sub-namespaces, renames one
exception and raises the PHP floor to 8.3.

### Classes in sub-namespaces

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

### Exception renamed

`Exception\InvalidQrBill` is now `Exception\InvalidQrBillException`, like every other
exception of the jonasarts packages. As in 1.x it extends the SPL
`\InvalidArgumentException` - not `Exception\InvalidArgumentException`, which is final - and
implements `Exception\SwissQrBillException`; a `catch` of either of these two keeps working.
A `catch (Exception\InvalidArgumentException)` does not catch it.

### Typed class constants

The class constants are typed now (`public const int LENGTH = 27;`). Reading them is
unchanged; every class is `final`, so nothing can redeclare them.

### Replacements for internal API

| 1.x (internal) | 2.0 (public) |
|---|---|
| `Checksum::mod10Recursive($digits)` | `Reference\QrReference::checkDigit($digits)` |
| `Payload::assertAmount($amount)` (marked `@internal`) | the same method, now public API |
| `Payload::assertCurrency($currency)` (marked `@internal`) | the same method, now public API |

### Lenient mode: removal postponed to 3.0

1.x announced that `Mode::LENIENT`, `Party::truncated()` and the address type K
(`AddressType::COMBINED`, `Party::combined()`) would be removed in 2.0. They stay in
2.0, still deprecated, and are removed in 3.0, so that `tcpdf2-bundle` 8.x can move to
2.0 before its own 9.0 removes the lenient mode. The deprecation notices now say
"removed in 3.0"; `Mode::LENIENT` is still the default of `QrBill::create()`. New code
passes `Mode::STRICT`.
