# Upgrade to 1.0

## From tcpdf2-bundle internals to swiss-qr-bill 1.0

`swiss-qr-bill` 1.0 contains the engine-free QR-bill core of
[jonasarts/tcpdf2-bundle](https://github.com/jonasarts/tcpdf2-bundle) 8.5.1, under new
names and without the term "ESR". This page is for code that used the bundle's internal
classes from `src/TCPDF/{Esr,Enum,Dto,Utils}` directly. Code that only uses the bundle's
public PDF API needs nothing from here.

### Class mapping

| tcpdf2-bundle 8.5.1 | swiss-qr-bill 1.0 |
|---|---|
| `Enum\EsrMode::MODE_S` / `MODE_K` | `AddressType::STRUCTURED` / `AddressType::COMBINED` (K deprecated) |
| `Enum\ReferenceType` | `ReferenceType` (same cases `QRR`, `SCOR`, `NON`) |
| `Esr\EsrParty` | `Party` |
| `Esr\EsrParty::truncated()` | `Party::truncated()` (deprecated, lenient mode) |
| `Esr\EsrParty::fromAddress(Address)` | no equivalent. Build the party with `Party::structured()`, or with `Party::truncated()` for the lenient behaviour |
| `Dto\Address::structured()` / `combined()` | `Party::structured()` / `Party::combined()` (K deprecated). They check and upper-case the country code like the DTO did |
| `Dto\Address` country check | `CountryCode` |
| `Esr\EsrBill::create()` | `QrBill::create()` |
| `Esr\EsrBill::$mode` | `QrBill::$addressType`. `QrBill::$mode` is now the `Mode` (strict or lenient) |
| `Esr\QrPayload::build()` | `Payload::build()` |
| `Utils\BankingUtils::modulo10()` | internal (`Checksum`). Use `QrReference::generate()` / `QrReference::isValid()` |
| `Utils\BankingUtils::breakStringIntoBlocks()` | `Format::blocks()` |
| `Utils\BankingUtils::generateESRReferenceNumber($bic, $ref)` | `QrReference::generate($payload, $prefix = '')`, see below |
| `\InvalidArgumentException` | `Exception\InvalidArgumentException`. It extends the SPL class, so existing `catch` blocks still work. All exceptions implement `Exception\SwissQrBillException` |

The remaining bundle classes (`EsrBillRenderer`, `EsrLayout`, `EsrInfoBlock(s)`,
`Dto\EsrPayment`, `Dto\AddressBoxOptions`) draw the payment part. They stay in the
bundle, because this library renders nothing.

### Same behaviour: lenient mode

`QrBill::create()` and `Payload::build()` in `Mode::LENIENT` (still the default) behave
like the bundle, bit for bit. They produce the same payload bytes, the same print forms
and the same exception messages for the same input. The one exception, since 1.0.1: a
control character in a value (a line break, a tab) is written as a blank. The bundle
wrote it as given, which broke the line structure of the payload and could shift the
amount or the reference. Two signature changes:

* `QrBill::create()` takes two more optional arguments, `Mode $mode = Mode::LENIENT`
  and `string $currency = 'CHF'`. `Payload::build()` takes `string $currency = 'CHF'`.
* The currency may be `CHF` or `EUR`. The bundle had `CHF` fixed.

Lenient mode, `Party::truncated()` and address type K are **deprecated since 1.0**; their
removal was announced for 2.0 and is postponed to 3.0 (see
[UPGRADE-2.0.md](UPGRADE-2.0.md)). Every use raises a silenced `E_USER_DEPRECATED`
(Symfony convention). PHPUnit and Symfony's deprecation handler report it, nothing else
changes.

### Changed: QR reference generation

`BankingUtils::generateESRReferenceNumber(?string $bankingCustomerIdentification,
string $referenceNumber)` becomes `QrReference::generate(string $payload, string $prefix
= '')`:

* prefix and payload are left-padded together to 26 digits, then the Modulo 10
  recursive check digit is appended (FR-INV BR-15);
* the old rule "exactly six digits customer identification" is gone. The prefix may
  have any length, as long as prefix and payload together have at most 26 digits;
* a reference of zeros only is rejected. The old call `(null, '')`, which returned 27
  zeros, now throws `Exception\InvalidArgumentException`.

New: `QrReference::isValid()` and `normalize()`, `CreditorReference::generate()`,
`isValid()`, `normalize()` and `format()`, `Iban` and `AccountRule`. A finished
reference or IBAN can now be checked instead of taken on trust.

### Moving to strict mode

Pass `Mode::STRICT` to `QrBill::create()`. Strict mode checks every rule of the IG and
throws `Exception\InvalidQrBill` with the list of every `Violation`. For the same valid
input it gives the same payload as lenient mode, except:

| Input | Lenient (bundle behaviour) | Strict |
|---|---|---|
| message over 140 characters | cut to 140 with "..." | `too_long` |
| any other field too long, characters outside the set | encoded as given (cut only through `Party::truncated()`) | `too_long`, `charset` |
| line breaks, tabs and other control characters | written as a blank (since 1.0.1) | `line_break`, `charset` |
| empty debtor | writes `S` and `CH` in the debtor group | writes the group as seven empty lines (IG 2.3, 4.1.5) |
| amount `0` | open amount | `amount`. Use `null` for an open amount |
| address type K | encoded | `address_type` |
| invalid reference, IBAN or account for the reference type | encoded as given | `reference`, `account` |
| QR reference in EUR | encoded | `reference` (IG 2.4, 2.12.1) |
| IBAN with whitespace or in lower case | encoded as given | encoded without whitespace, upper-cased |

Strict mode changes no data. Clean the values when they are entered: call
`Text::normalize()` (CR/LF/TAB to a blank, blanks collapsed and trimmed) and check each
field with `Validator::field()`.
