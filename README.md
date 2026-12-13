swiss-qr-bill
=============

An engine-free PHP library for the Swiss QR-bill (QR-Rechnung, QR-facture), for bills
in CHF and EUR. It follows the SIX *Swiss Implementation Guidelines QR-bill* (IG) and is
the single source of the QR-bill rules for
[jonasarts/tcpdf2-bundle](https://github.com/jonasarts/tcpdf2-bundle) and other
applications.

[![CI](https://github.com/jonasarts/swiss-qr-bill/actions/workflows/ci.yml/badge.svg)](https://github.com/jonasarts/swiss-qr-bill/actions/workflows/ci.yml)

Installation
------------

```bash
composer require jonasarts/swiss-qr-bill
```

Requires PHP 8.2 or newer with `ext-ctype` and `ext-mbstring`. There are no other
runtime dependencies.

Scope
-----

The library:

* builds the **SPC payload** (the content of the Swiss QR Code) from creditor, debtor,
  account, amount, currency, reference and message;
* creates and validates the **QR reference (QRR)** and the **Creditor Reference
  (SCOR, ISO 11649)**;
* validates **IBAN and QR-IBAN** and enforces the combination of reference type and
  account;
* checks texts against the **character set and field lengths** of the IG and reports
  every breach with a stable code (strict mode);
* provides the **print forms**: IBAN in groups of four, grouped reference, amount with
  a blank as thousands separator.

It does **not**:

* render anything: no QR code image, no Swiss cross, no layout, no labels in any
  language, no PDF. Every consumer draws the payment part itself and takes only the
  payload and the print forms from here;
* fill the billing information (`StrdBkgInf`, e.g. Swico) or the alternative procedures
  (`AltPmt`). Those lines stay empty;
* read or parse a QR code payload.

Example: strict mode, for an invoicing application
--------------------------------------------------

Strict mode never changes data. It either returns a bill whose payload is valid by the
IG, or throws `InvalidQrBill` with every violation found.

```php
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Exception\InvalidQrBill;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\QrReference;

try {
    $bill = QrBill::create(
        AddressType::STRUCTURED,
        Party::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH'),
        Party::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH'),
        qrIban: 'CH4431999123000889012',
        iban: 'CH5800791123000889012',
        amount: 199700,                                // CHF 1 997.00, in centimes
        reference: QrReference::generate('12026000042', '123456'),
        subject: 'Invoice 2026-0042',
        mode: Mode::STRICT,
    );
} catch (InvalidQrBill $e) {
    foreach ($e->violations as $violation) {
        // e.g. "debtor.city" "required" "The city must be filled in."
        echo $violation->field, ' ', $violation->code, ' ', $violation->detail, "\n";
    }
    throw $e;
}

$bill->qrPayload();          // the content of the Swiss QR Code (34 lines, LF)
$bill->ibanFormatted;        // "CH44 3199 9123 0008 8901 2"
$bill->referenceFormatted;   // "00 00000 00123 45612 02600 00422"
$bill->amountPrinted;        // "1 997.00"
```

An application checks single fields when the data is entered, and the whole bill
before it issues the invoice:

```php
use jonasarts\SwissQrBill\Field;
use jonasarts\SwissQrBill\Text;
use jonasarts\SwissQrBill\Validator;

$city = Text::normalize($input);                     // "Biel\n" -> "Biel"
$violations = Validator::field(Field::CITY, $city);  // [] if valid
```

A bill in **EUR** takes a Creditor Reference or no reference. The QR reference and
the QR-IBAN are for CHF only (IG 2.4, 2.12.1). For EUR, `Validator::notices()` returns
hints about data that may not reach the creditor once EUR runs as SEPA Credit Transfer.
The bill stays valid, and the application's UI decides whether to show them:

```php
use jonasarts\SwissQrBill\CreditorReference;
use jonasarts\SwissQrBill\Validator;

$reference = CreditorReference::generate('12026000042'); // "RF3712026000042"
$bill = QrBill::create(AddressType::STRUCTURED, $creditor, $debtor, $qrIban, $iban,
    5000, $reference, 'Invoice 2026-0042', Mode::STRICT, 'EUR');

foreach (Validator::notices($debtor, $reference, 'Invoice 2026-0042', 'EUR') as $notice) {
    echo $notice->code, ' ', $notice->norm, "\n"; // e.g. eur_debtor_address
}
```

Example: lenient mode, for a legacy PDF bundle (deprecated)
-----------------------------------------------------------

Lenient mode is the behaviour of `tcpdf2-bundle` 8.5.1, bit for bit: it trims the
message and cuts it to 140 characters, writes `S` and `CH` for an empty debtor and
checks nothing but the amount range and the currency. It exists so that documents
already issued stay the same. The one exception, since 1.0.1: a control character such
as a line break or a tab is written as a blank, so no value can break a line of the
payload and shift the amount or the reference. Lenient mode is **deprecated since 1.0 and removed in
2.0**. Each use raises a silenced `E_USER_DEPRECATED`. It is still the default of
`QrBill::create()` until 2.0, so new code should always pass `Mode::STRICT`.

```php
use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party;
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

Users of the former `tcpdf2-bundle` classes find the mapping in [UPGRADE.md](UPGRADE.md).

Violation codes
---------------

Strict mode reports each breach as a `Violation` with a field, a stable code, an
English detail and, for text rules, the 1-based character position:

| Code | Rule | Norm |
|---|---|---|
| `charset` | a character outside the QR-bill character set, or invalid UTF-8 | IG 2.3, 4.1.1 |
| `line_break` | CR, LF or TAB in a field | IG 2.3, 4.1.4, 4.1.1 |
| `too_long` | name 70, street 70, building number 16, postal code 16, town 35, message 140 characters | IG 2.3, 4.2.2 |
| `required` | creditor name, postal code, town, country; the same for a debtor that is given | IG 2.3, 4.2.2, 4.1.5, 4.3.1 |
| `address_type` | address type K (combined), no longer permitted since 21 November 2025 | IG 2.3, 4.2.2 `AdrTp` |
| `country` | not an assigned ISO 3166-1 alpha-2 code in upper case | IG 2.3, 4.2.2 `Ctry` |
| `amount` | 0 (`null` is the open amount), negative, above 999 999 999.99 | IG 2.3, 4.2.2 `Amt` |
| `currency` | neither CHF nor EUR | IG 2.3, 4.2.2 `Ccy` |
| `reference` | invalid QR reference or Creditor Reference, NON with a value, a QR reference in EUR | IG 2.3, 4.2.2 `Ref`; IG 2.4, 2.12.1 |
| `account` | invalid CH/LI IBAN, or the wrong account for the reference type | IG 2.3, 4.2.2 `IBAN`, `Tp` |

Hints from `Validator::notices()` (EUR only, never a violation):
`eur_debtor_address` (IG 2.4, 4.2.2 `UltmtDbtr`; 5.1.4) and
`eur_message_with_reference` (IG 2.4, 4.2.2 `Ustrd`; 4.3.3).

Normative basis
---------------

* **SIX *Swiss Implementation Guidelines for the QR-bill* 2.3** (valid from 21 November
  2025 until November 2027). Every rule in the code cites its chapter and element.
* **IG 2.4** (valid from 14 November 2026). It brings no technical change for bills in
  CHF. For EUR it limits the references to the Creditor Reference or none, which the
  strict mode enforces. See [IG 2.4 delta](docs/ig-2.4-delta.md).
* The business rules of the consuming applications (for example FR-INV BR-15 for
  references) are cited where they apply.

Two independent checks run in the test suite:

* the example bills of IG 2.3 and 2.4, Annex A, are rebuilt and compared byte for byte
  (`tests/fixtures/six-samples`);
* a differential test compares the payload with
  [sprain/swiss-qr-bill](https://github.com/sprain/php-swiss-qr-bill) (dev dependency
  only) over a matrix of bills. Every difference is deliberate and documented with its
  IG citation in [Differences to sprain](docs/differences-to-sprain.md).

Documentation
-------------

* [Documentation index](docs/index.md): all classes, references, accounts, strict and
  lenient mode, EUR
* [Upgrading from tcpdf2-bundle](UPGRADE.md)
* [Change log](CHANGELOG.md)

License
-------

This library is released under the MIT license. See [LICENSE](LICENSE).
