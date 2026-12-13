# Setting up the library

## Requirements

- PHP 8.3 or higher
- the `ctype` and `mbstring` extensions

There are no other runtime dependencies. The library needs no framework; it is not a
Symfony bundle and registers no services.

## Install the library

Execute this console command in your project:

```bash
composer require jonasarts/swiss-qr-bill
```

## Scope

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

## Normative basis

* **SIX *Swiss Implementation Guidelines for the QR-bill* 2.3** (valid from 21 November
  2025 until November 2027). Every rule in the code cites its chapter and element.
* **IG 2.4** (valid from 14 November 2026). It brings no technical change for bills in
  CHF. For EUR it limits the references to the Creditor Reference or none, which the
  strict mode enforces. See [IG QR-bill 2.4 against 2.3](07-ig-2.4-delta.md).
* The business rules of the consuming applications (for example FR-INV BR-15 for
  references) are cited where they apply.

## That's it

Check out the docs for information on how to use the library! [Return to the index.](index.md)
