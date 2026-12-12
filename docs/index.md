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
| `QrReference` | `QrReference::generate()` builds a 27-digit QR reference with its check digit. |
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

Development
-----------

* [Contributing](../CONTRIBUTING.md)
* [Change log](../CHANGELOG.md)
