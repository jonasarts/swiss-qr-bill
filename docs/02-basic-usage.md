# Using the library

All classes are in the namespace `jonasarts\SwissQrBill\` and its sub-namespaces
(see the [public API](05-api-reference.md)). Amounts are integers in centimes. Every
exception implements `Exception\SwissQrBillException`.

## A bill for an invoicing application

Build the bill in strict mode. It never changes data: it either returns a bill whose
payload is valid by the IG, or throws `InvalidQrBillException` with every violation
found.

```php
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\QrReference;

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
} catch (InvalidQrBillException $e) {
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

`Mode::LENIENT` is still the default of `QrBill::create()`, but deprecated; always pass
`Mode::STRICT` (see [lenient mode](04-lenient-mode.md)).

## Checking fields at data entry

An application checks single fields when the data is entered, and the whole bill
before it issues the invoice. Normalise first, then check one field:

```php
use jonasarts\SwissQrBill\Validation\Field;
use jonasarts\SwissQrBill\Validation\Text;
use jonasarts\SwissQrBill\Validation\Validator;

$city = Text::normalize($input);                     // "Biel\n" -> "Biel"
$violations = Validator::field(Field::CITY, $city);  // [] if valid
```

`Validator::field()` reports `required` for an empty name, postal code, city or
country; an application with an optional debtor calls it only once the debtor is given.
All codes: [strict mode and validation](03-strict-mode.md).

## Bills in EUR

A bill in **EUR** takes a Creditor Reference or no reference. The QR reference and
the QR-IBAN are for CHF only (IG 2.4, 2.12.1). For EUR, `Validator::notices()` returns
hints about data that may not reach the creditor once EUR runs as SEPA Credit Transfer.
The bill stays valid, and the application's UI decides whether to show them:

```php
use jonasarts\SwissQrBill\Reference\CreditorReference;
use jonasarts\SwissQrBill\Validation\Validator;

$reference = CreditorReference::generate('12026000042'); // "RF3712026000042"
$bill = QrBill::create(AddressType::STRUCTURED, $creditor, $debtor, $qrIban, $iban,
    5000, $reference, 'Invoice 2026-0042', Mode::STRICT, 'EUR');

foreach (Validator::notices($debtor, $reference, 'Invoice 2026-0042', 'EUR') as $notice) {
    echo $notice->code, ' ', $notice->norm, "\n"; // e.g. eur_debtor_address
}
```

## References

FR-INV BR-15 examples:

```php
use jonasarts\SwissQrBill\Reference\CreditorReference;
use jonasarts\SwissQrBill\Reference\QrReference;

QrReference::generate('12026000042');            // "000000000000000120260000428"
QrReference::generate('12026000042', '123456');  // "000000000123456120260000422"
QrReference::isValid('21 00000 00003 13947 14300 09017'); // true
QrReference::checkDigit('00000000000000012026000042');    // 8

CreditorReference::generate('12026000042');      // "RF3712026000042"
CreditorReference::isValid('rf37 1202 6000 042'); // true
CreditorReference::format('RF3712026000042');    // "RF37 1202 6000 042"
```

Generation throws `Exception\InvalidArgumentException` for an input that cannot become a
valid reference (non-digits, more than 26 digits, zeros only; for SCOR a payload that is
empty, longer than 21 characters or not A-Z/0-9). A Creditor Reference built from letters
cannot detect every transposition: ISO 11649 reads a letter as two digits, so "B1" and
"1B" (also "M2"/"2M", "X3"/"3X") give the same number.

## Accounts

FR-MDM FR-9a/9b examples:

```php
use jonasarts\SwissQrBill\Account\AccountRule;
use jonasarts\SwissQrBill\Account\Iban;
use jonasarts\SwissQrBill\Reference\ReferenceType;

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
