jonasarts swiss-qr-bill
=======================

The library is pre-1.0; the API below may still change until 1.0.0.

Classes
-------

All in the namespace `jonasarts\SwissQrBill\`. Amounts are integers in centimes.

| Class | Purpose |
|---|---|
| `QrBill` | `QrBill::create()` normalises one bill: account selected by reference type, IBAN and reference grouped, amount printed, message cut to 140 characters; `qrPayload()` returns the SPC payload. |
| `Payload` | `Payload::build()` writes the 34-line SPC payload. |
| `Party` | Creditor or debtor. `Party::structured()` / `Party::combined()` (deprecated address type K) check the country code; `Party::truncated()` cuts over-long fields with "..." (lenient mode). |
| `AddressType` | `STRUCTURED` (`S`) or `COMBINED` (`K`, deprecated). |
| `ReferenceType` | `QRR`, `SCOR` or `NON`, detected from the reference. |
| `QrReference` | QR reference (QRR, 27 digits): `generate($payload, $prefix = '')` pads prefix and payload with zeros to 26 digits and appends the Modulo 10 recursive check digit; `isValid()` checks length, check digit and "not zeros only"; `normalize()` removes whitespace. |
| `CreditorReference` | Creditor Reference (SCOR, ISO 11649): `generate($payload)` for 1-21 characters A-Z/0-9 (upper-cased) adds "RF" and the MOD 97-10 check digits; `isValid()` ignores whitespace and case; `normalize()`; `format()` prints groups of four. |
| `Format` | `Format::blocks()` groups a value for print. |
| `CountryCode` | Two letters, upper-cased. |
| `Mode` | `LENIENT` - the behaviour of `tcpdf2-bundle` 8.5.1; `STRICT` follows. |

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

Development
-----------

* [Contributing](../CONTRIBUTING.md)
* [Change log](../CHANGELOG.md)
