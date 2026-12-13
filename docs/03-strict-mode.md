# Strict mode and validation

`QrBill::create(..., Mode::STRICT)` never changes data: it either returns a bill whose
payload is valid by the IG, or throws `Exception\InvalidQrBillException`, whose
`violations` hold every breach (no early exit). `Validator::bill()` takes the same
arguments and returns the same list without throwing.

```php
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;

try {
    $bill = QrBill::create(AddressType::STRUCTURED, $creditor, $debtor, $qrIban, $iban,
        199700, '210000000003139471430009017', 'Order 42', Mode::STRICT);
} catch (InvalidQrBillException $e) {
    foreach ($e->violations as $violation) {
        // e.g. "debtor.city", "required", "The city must be filled in."
        echo $violation->field, ' ', $violation->code, ' ', $violation->detail, "\n";
    }
}
```

## Violation codes

Each breach is a `Validation\Violation` with a field, a stable code, an English detail
and, for text rules, the 1-based character position:

| Code | Rule | Norm |
|---|---|---|
| `charset` | a character outside the set, or invalid UTF-8; `position` of the first | IG 2.3, 4.1.1 |
| `line_break` | CR, LF or TAB in a field; `position` of the first | IG 2.3, 4.1.4, 4.1.1 |
| `too_long` | name 70, street 70, building number 16, postal code 16, city 35, message 140 - in characters | IG 2.3, 4.2.2 |
| `required` | creditor name, postal code, city, country; the same for a debtor that is not empty; blanks only count as empty | IG 2.3, 4.2.2, 4.1.5, 4.1.3, 4.3.1 |
| `address_type` | address type K, no longer permitted since 21 November 2025 | IG 2.3, 4.2.2 `AdrTp`; E-QB3 |
| `country` | not an assigned ISO 3166-1 alpha-2 code, exactly as encoded (upper case) | IG 2.3, 4.2.2 `Ctry` |
| `amount` | 0 (use null for an open amount), negative, above 999 999 999.99 | IG 2.3, 4.2.2 `Amt` |
| `currency` | neither CHF nor EUR | IG 2.3, 4.2.2 `Ccy` |
| `reference` | invalid QR reference or Creditor Reference, NON with a value ("0"), a QR reference in EUR | IG 2.3, 4.2.2 `Ref`; IG 2.4, 2.12.1 |
| `account` | invalid IBAN, or the wrong account for the reference type | IG 2.3, 4.2.2 `IBAN`, `Tp` |

Party fields are reported as `creditor.<field>` / `debtor.<field>` (`name`, `street`,
`building_number`, `postal_code`, `city`, `country`), the others as `address_type`,
`amount`, `currency`, `reference`, `account` and `message`.

The country list is `resources/iso-3166-1-alpha-2.php` (source and date in its header).

## Strict against lenient

What strict does differently from lenient, for the same input:

* nothing is trimmed or cut - an over-long value is `too_long`;
* the IBAN and the reference are encoded without whitespace, the IBAN and a Creditor
  Reference upper-cased (ISO 11649; lenient keeps a Creditor Reference as given);
* an empty debtor (`Party::isEmpty()`) is encoded as an empty group (IG 2.3, 4.1.5);
  lenient writes its address type `S` and country `CH`, as `tcpdf2-bundle` did. For
  any other valid input both modes yield the same payload.

## Bills in EUR and notices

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
use jonasarts\SwissQrBill\Validation\Validator;

foreach (Validator::notices($debtor, $reference, $subject, 'EUR') as $notice) {
    // "debtor" eur_debtor_address "IG 2.4, 4.2.2 UltmtDbtr; 5.1.4"
    echo $notice->field, ' ', $notice->code, ' ', $notice->norm, "\n";
}
```

| Code | When (EUR only) | Norm |
|---|---|---|
| `eur_debtor_address` | the debtor has an address (street, building number, postal code, town) | IG 2.4, 4.2.2 `UltmtDbtr`; 5.1.4 |
| `eur_message_with_reference` | a message next to a structured reference (QRR or SCOR) | IG 2.4, 4.2.2 `Ustrd`; 4.3.3 |

The IG 2.4 changes and what they mean here: [IG QR-bill 2.4 against 2.3](07-ig-2.4-delta.md).
