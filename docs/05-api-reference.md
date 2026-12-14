# Public API

The public API below is stable within a major version (SemVer). Amounts are integers in
centimes. Classes in `jonasarts\SwissQrBill\Internal\` and members marked `@internal`
are not part of it.

## `jonasarts\SwissQrBill\`

| Class | Purpose |
|---|---|
| `QrBill` | `QrBill::create()` builds one bill: account selected by reference type, IBAN and reference grouped, amount printed. `Mode::STRICT` checks everything and throws `Exception\InvalidQrBillException` with every `Violation`; `Mode::LENIENT` (deprecated, still the default) cuts the message to 140 characters. `qrPayload()` returns the SPC payload. |
| `Mode` | `STRICT` - the IG, no less; `LENIENT` (deprecated, removed in 3.0) - the behaviour of `tcpdf2-bundle` 8.5.1. |
| `Payload` | `Payload::build()` writes the 34-line SPC payload as `tcpdf2-bundle` did (no checks beyond amount and currency). `assertAmount()` and `assertCurrency()` reject what the QR-bill cannot carry (IG 2.3, 4.2.2 `Amt`, `Ccy`). |
| `Format` | `Format::blocks()` groups a value for print. |

## `jonasarts\SwissQrBill\Reference\`

| Class | Purpose |
|---|---|
| `ReferenceType` | `QRR`, `SCOR` or `NON`, detected from the reference; `requiresQrIban()` is true for QRR only. |
| `QrReference` | QR reference (QRR, 27 digits): `generate($payload, $prefix = '')` pads prefix and payload with zeros to 26 digits and appends the Modulo 10 recursive check digit; `checkDigit($digits)` computes that digit alone; `isValid()` checks length, check digit and "not zeros only"; `normalize()` removes whitespace. |
| `CreditorReference` | Creditor Reference (SCOR, ISO 11649): `generate($payload)` for 1-21 characters A-Z/0-9 (upper-cased) adds "RF" and the MOD 97-10 check digits; `isValid()` ignores whitespace and case; `normalize()`; `format()` prints groups of four. |

## `jonasarts\SwissQrBill\Account\`

| Class | Purpose |
|---|---|
| `Iban` | The account, a CH or LI IBAN: `Iban::fromString()` removes whitespace, upper-cases and checks country, length 21, structure and the ISO 13616 check digits; `isValid()` for forms; `toString()`, `format()` (groups of four); `isQrIban()` for an IID of 30000-31999. |
| `AccountRule` | `AccountRule::check($iban, $referenceType)` returns a `Violation` (field and code `account`) unless QRR goes with a QR-IBAN and SCOR/NON with a plain IBAN; null if they fit. |

## `jonasarts\SwissQrBill\Party\`

| Class | Purpose |
|---|---|
| `Party` | Creditor or debtor. `Party::structured()` / `Party::combined()` (deprecated address type K) check the country code; `Party::truncated()` (deprecated, lenient mode) cuts over-long fields with "..."; `isEmpty()` - no name and no address. |
| `AddressType` | `STRUCTURED` (`S`) or `COMBINED` (`K`, deprecated). |
| `CountryCode` | Two letters, upper-cased (form only; the strict mode checks against the ISO 3166-1 list). |

## `jonasarts\SwissQrBill\Validation\`

| Class | Purpose |
|---|---|
| `Validator` | The strict checks, side-effect free: `bill()`, `party()`, `field()` return a list of `Violation`s; `notices()` a list of `Notice`s. |
| `Violation` | One breach of a rule: `field`, stable `code` (the class constants), English `detail`, `position` (1-based character, or null). |
| `Notice` | A hint about a valid bill that may lose data on its way (EUR): `field`, stable `code`, English `detail`, `norm`. Never a breach. |
| `Field` | The checked text fields: `NAME`, `STREET`, `BUILDING_NUMBER`, `POSTAL_CODE`, `CITY`, `COUNTRY`, `MESSAGE`, with `maxLength()` and `isRequired()`. |
| `Charset` | The character set of IG 2.3, 4.1.1: `isAllowed($codePoint)`, `isValid($string)`. |
| `Text` | `Text::normalize()`: CR/LF/TAB to blank, blanks collapsed and trimmed - for data entry. |

## `jonasarts\SwissQrBill\Exception\`

| Class | Purpose |
|---|---|
| `SwissQrBillException` | The base interface of every exception the library throws. |
| `InvalidArgumentException` | An input that cannot become a valid value (reference, IBAN, amount, currency, country code). Extends the SPL `\InvalidArgumentException`. |
| `InvalidQrBillException` | Strict mode rejected a bill; `violations` holds every breach. Extends the SPL `\InvalidArgumentException` (not the final `InvalidArgumentException` above) and implements `SwissQrBillException`. |
