jonasarts swiss-qr-bill
=======================

The public API below is stable from 1.0.0 on (SemVer). Installation, examples and scope:
[README](../README.md); from the internal classes of `tcpdf2-bundle`: [UPGRADE](../UPGRADE.md).

Classes
-------

All in the namespace `jonasarts\SwissQrBill\`. Amounts are integers in centimes.

| Class | Purpose |
|---|---|
| `QrBill` | `QrBill::create()` builds one bill: account selected by reference type, IBAN and reference grouped, amount printed. `Mode::STRICT` checks everything and throws `Exception\InvalidQrBill` with every `Violation`; `Mode::LENIENT` (deprecated, still the default) cuts the message to 140 characters. `qrPayload()` returns the SPC payload. |
| `Payload` | `Payload::build()` writes the 34-line SPC payload as `tcpdf2-bundle` did (no checks beyond amount and currency). |
| `Party` | Creditor or debtor. `Party::structured()` / `Party::combined()` (deprecated address type K) check the country code; `Party::truncated()` (deprecated, lenient mode) cuts over-long fields with "..."; `isEmpty()` - no name and no address. |
| `AddressType` | `STRUCTURED` (`S`) or `COMBINED` (`K`, deprecated). |
| `ReferenceType` | `QRR`, `SCOR` or `NON`, detected from the reference; `requiresQrIban()` is true for QRR only. |
| `QrReference` | QR reference (QRR, 27 digits): `generate($payload, $prefix = '')` pads prefix and payload with zeros to 26 digits and appends the Modulo 10 recursive check digit; `isValid()` checks length, check digit and "not zeros only"; `normalize()` removes whitespace. |
| `CreditorReference` | Creditor Reference (SCOR, ISO 11649): `generate($payload)` for 1-21 characters A-Z/0-9 (upper-cased) adds "RF" and the MOD 97-10 check digits; `isValid()` ignores whitespace and case; `normalize()`; `format()` prints groups of four. |
| `Iban` | The account, a CH or LI IBAN: `Iban::fromString()` removes whitespace, upper-cases and checks country, length 21, structure and the ISO 13616 check digits; `isValid()` for forms; `toString()`, `format()` (groups of four); `isQrIban()` for an IID of 30000-31999. |
| `AccountRule` | `AccountRule::check($iban, $referenceType)` returns a `Violation` (field and code `account`) unless QRR goes with a QR-IBAN and SCOR/NON with a plain IBAN; null if they fit. |
| `Validator` | The strict checks, side-effect free: `bill()`, `party()`, `field()` return a list of `Violation`s; `notices()` a list of `Notice`s. |
| `Notice` | A hint about a valid bill that may lose data on its way (EUR): `field`, stable `code`, English `detail`, `norm`. Never a breach. |
| `Field` | The checked text fields: `NAME`, `STREET`, `BUILDING_NUMBER`, `POSTAL_CODE`, `CITY`, `COUNTRY`, `MESSAGE`, with `maxLength()` and `isRequired()`. |
| `Charset` | The character set of IG 2.3, 4.1.1: `isAllowed($codePoint)`, `isValid($string)`. |
| `Text` | `Text::normalize()`: CR/LF/TAB to blank, blanks collapsed and trimmed - for data entry. |
| `Violation` | One breach of a rule: `field`, stable `code` (the class constants), English `detail`, `position` (1-based character, or null). |
| `Format` | `Format::blocks()` groups a value for print. |
| `CountryCode` | Two letters, upper-cased (form only; the strict mode checks against the ISO 3166-1 list). |
| `Mode` | `STRICT` - the IG, no less; `LENIENT` (deprecated) - the behaviour of `tcpdf2-bundle` 8.5.1. |

Every exception implements `Exception\SwissQrBillException`.

```php
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Party;
use jonasarts\SwissQrBill\QrBill;

$bill = QrBill::create(
    AddressType::STRUCTURED,
    Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
    Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
    qrIban: 'CH4431999123000889012',
    iban: 'CH5800791123000889012',
    amount: 199700,                       // CHF 1 997.00
    reference: '210000000003139471430009017',
    subject: 'Order from 15.06.2026',
);

$bill->qrPayload();          // the content of the Swiss QR Code
$bill->ibanFormatted;        // "CH44 3199 9123 0008 8901 2"
$bill->referenceFormatted;   // "21 00000 00003 13947 14300 09017"
$bill->amountPrinted;        // "1 997.00"
```

References (FR-INV BR-15 examples):

```php
use jonasarts\SwissQrBill\CreditorReference;
use jonasarts\SwissQrBill\QrReference;

QrReference::generate('12026000042');            // "000000000000000120260000428"
QrReference::generate('12026000042', '123456');  // "000000000123456120260000422"
QrReference::isValid('21 00000 00003 13947 14300 09017'); // true

CreditorReference::generate('12026000042');      // "RF3712026000042"
CreditorReference::isValid('rf37 1202 6000 042'); // true
CreditorReference::format('RF3712026000042');    // "RF37 1202 6000 042"
```

Generation throws `Exception\InvalidArgumentException` for an input that cannot become a
valid reference (non-digits, more than 26 digits, zeros only; for SCOR a payload that is
empty, longer than 21 characters or not A-Z/0-9). A Creditor Reference built from letters
cannot detect every transposition: ISO 11649 reads a letter as two digits, so "B1" and
"1B" (also "M2"/"2M", "X3"/"3X") give the same number.

Accounts (FR-MDM FR-9a/9b examples):

```php
use jonasarts\SwissQrBill\AccountRule;
use jonasarts\SwissQrBill\Iban;
use jonasarts\SwissQrBill\ReferenceType;

Iban::isValid('CH93 0076 2011 6238 5295 7');     // true
Iban::isValid('CH93 0076 2011 6238 5295 8');     // false - check digits
$qrIban = Iban::fromString('ch44 3199 9123 0008 8901 2');
$qrIban->toString();                             // "CH4431999123000889012"
$qrIban->format();                               // "CH44 3199 9123 0008 8901 2"
$qrIban->isQrIban();                             // true - IID 31999

AccountRule::check($qrIban, ReferenceType::QRR); // null
AccountRule::check($qrIban, ReferenceType::SCOR);
// Violation('account', 'account', 'Reference type SCOR requires a plain IBAN, CH44 3199 9123 0008 8901 2 is a QR-IBAN')
```

`Iban::fromString()` throws `Exception\InvalidArgumentException` for an invalid IBAN.
The account number of a CH or LI IBAN may contain letters (ISO 13616); there the
modulo 97 cannot detect every replacement of a digit by a letter or the other way round
(a letter counts as two digits), e.g. `CH93 0076 2011 6T38 5295 7` is valid.
In lenient mode `QrBill::create()` does not check the accounts; it picks one by
reference type, as `tcpdf2-bundle` did. Strict mode does.

Strict mode
-----------

`QrBill::create(..., Mode::STRICT)` never changes data: it either returns a bill whose
payload is valid by the IG, or throws `Exception\InvalidQrBill`, whose `violations` hold
every breach (no early exit). `Validator::bill()` takes the same arguments and returns
the same list without throwing.

```php
use jonasarts\SwissQrBill\Exception\InvalidQrBill;
use jonasarts\SwissQrBill\Mode;

try {
    $bill = QrBill::create(AddressType::STRUCTURED, $creditor, $debtor, $qrIban, $iban,
        199700, '210000000003139471430009017', 'Order 42', Mode::STRICT);
} catch (InvalidQrBill $e) {
    foreach ($e->violations as $violation) {
        // e.g. "debtor.city", "required", "The city must be filled in."
        echo $violation->field, ' ', $violation->code, ' ', $violation->detail, "\n";
    }
}
```

| Code | Rule | Norm |
|---|---|---|
| `charset` | a character outside the set, or invalid UTF-8; `position` of the first | IG 2.3, 4.1.1 |
| `line_break` | CR, LF or TAB in a field; `position` of the first | IG 2.3, 4.1.4, 4.1.1 |
| `too_long` | name 70, street 70, building number 16, postal code 16, city 35, message 140 - in characters | IG 2.3, 4.2.2 |
| `required` | creditor name, postal code, city, country; the same for a debtor that is not empty; blanks only count as empty | IG 2.3, 4.2.2, 4.1.5, 4.1.3, 4.3.1 |
| `address_type` | address type K | IG 2.3, 4.2.2 `AdrTp`; E-QB3 |
| `country` | not an assigned ISO 3166-1 alpha-2 code, exactly as encoded (upper case) | IG 2.3, 4.2.2 `Ctry` |
| `amount` | 0 (use null for an open amount), negative, above 999 999 999.99 | IG 2.3, 4.2.2 `Amt` |
| `currency` | neither CHF nor EUR | IG 2.3, 4.2.2 `Ccy` |
| `reference` | invalid QR reference or Creditor Reference, NON with a value ("0"), a QR reference in EUR | IG 2.3, 4.2.2 `Ref`; IG 2.4, 2.12.1 |
| `account` | invalid IBAN, or the wrong account for the reference type | IG 2.3, 4.2.2 `IBAN`, `Tp` |

Party fields are reported as `creditor.<field>` / `debtor.<field>` (`name`, `street`,
`building_number`, `postal_code`, `city`, `country`), the others as `address_type`,
`amount`, `currency`, `reference`, `account` and `message`.

What strict does differently from lenient, for the same input:

* nothing is trimmed or cut - an over-long value is `too_long`;
* the IBAN and the reference are encoded without whitespace, the IBAN and a Creditor
  Reference upper-cased (ISO 11649; lenient keeps a Creditor Reference as given);
* an empty debtor (`Party::isEmpty()`) is encoded as an empty group (IG 2.3, 4.1.5);
  lenient writes its address type `S` and country `CH`, as `tcpdf2-bundle` did. For
  any other valid input both modes yield the same payload.

At data entry (OQ-QB1), normalise first, then check one field:

```php
use jonasarts\SwissQrBill\Field;
use jonasarts\SwissQrBill\Text;
use jonasarts\SwissQrBill\Validator;

$city = Text::normalize($input);           // "Biel\n" -> "Biel"
$violations = Validator::field(Field::CITY, $city);   // [] if valid
```

`Validator::field()` reports `required` for an empty name, postal code, city or
country; an application with an optional debtor calls it only once the debtor is given.
The country list is `resources/iso-3166-1-alpha-2.php` (source and date in its header).

Lenient mode is deprecated
--------------------------

`Mode::LENIENT`, `Party::truncated()` and the address type K
(`AddressType::COMBINED`, `Party::combined()`) are deprecated since 1.0 and removed in
2.0 - use `Mode::STRICT`. Each use raises a silenced `E_USER_DEPRECATED` (Symfony
convention): `QrBill::create()` in lenient mode (also as the default) once, plus once
for type K; `Party::truncated()`, `Party::combined()` and `Payload::build()` with type K
once per call. Lenient mode's output is unchanged.

Bills in CHF and EUR are accepted (`currency` parameter, default `CHF`). A QR reference
(and so a QR-IBAN) is for CHF only (IG 2.4, 2.10, 2.12.1); a bill in EUR takes a
Creditor Reference or none (IG 2.4, "Change control"). The strict mode reports QRR in
EUR as `reference`; the lenient mode does not check it.

The library rejects only what the IG forbids. Where the IG 2.4 notes for EUR that data
"will not be forwarded" or that its transfer "is not guaranteed" once EUR is settled as
SEPA Credit Transfer (by November 2027 at the latest), `Validator::notices()` returns a
hint instead - the bill stays valid, the strict mode does not throw, and whether to show
the hint is up to the application's UI:

```php
use jonasarts\SwissQrBill\Validator;

foreach (Validator::notices($debtor, $reference, $subject, 'EUR') as $notice) {
    // "debtor" eur_debtor_address "IG 2.4, 4.2.2 UltmtDbtr; 5.1.4"
    echo $notice->field, ' ', $notice->code, ' ', $notice->norm, "\n";
}
```

| Code | When (EUR only) | Norm |
|---|---|---|
| `eur_debtor_address` | the debtor has an address (street, building number, postal code, town) | IG 2.4, 4.2.2 `UltmtDbtr`; 5.1.4 |
| `eur_message_with_reference` | a message next to a structured reference (QRR or SCOR) | IG 2.4, 4.2.2 `Ustrd`; 4.3.3 |

The IG 2.4 changes and what they mean here: [IG 2.4 delta](ig-2.4-delta.md).

Verification
------------

* The example bills of IG 2.3 and 2.4, Annex A, are rebuilt in strict mode and compared
  byte for byte (`tests/Unit/SixSamplesTest.php`, sources in
  `tests/fixtures/six-samples/README.md`). The Creditor Reference of example 4 has wrong
  check digits in both IG versions; the strict mode rejects it.
* A differential test compares the strict payload with sprain/swiss-qr-bill (dev only)
  over a matrix of bills in CHF and EUR. Every difference and its IG citation:
  [Differences to sprain](differences-to-sprain.md).

Development
-----------

* [Contributing](../CONTRIBUTING.md)
* [Upgrade](../UPGRADE.md)
* [Change log](../CHANGELOG.md)
