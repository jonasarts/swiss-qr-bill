swiss-qr-bill
=============

An engine-free PHP library for the Swiss QR-bill (QR-Rechnung), following the SIX
*Swiss Implementation Guidelines QR-bill* (IG 2.3; 2.4 for CHF without technical
change), for bills in CHF and EUR. It is meant to be the single source of the QR-bill
rules for [jonasarts/tcpdf2-bundle](https://github.com/jonasarts/tcpdf2-bundle) and other
applications.

[![CI](https://github.com/jonasarts/swiss-qr-bill/actions/workflows/ci.yml/badge.svg)](https://github.com/jonasarts/swiss-qr-bill/actions/workflows/ci.yml)

**Status: pre-1.0.** The payload and print forms moved from `tcpdf2-bundle` 8.5.1
are in place, with the bundle's behaviour (the lenient mode, now deprecated); QR
references, Creditor References and accounts are validated; the strict mode checks
character set, field lengths and every other IG rule and reports each violation. The
public API may change until 1.0.0.

Scope
-----

The library will:

* build the **SPC payload** (the content of the Swiss QR Code) from creditor,
  debtor, account, amount, reference and message;
* create and validate the **QR Reference (QRR)** and the **Creditor Reference
  (SCOR, ISO 11649)**;
* validate **IBAN and QR-IBAN** and enforce the combination of reference type and
  account;
* check texts against the **character set and field lengths** of the IG;
* provide the **print forms** (IBAN in groups of four, grouped reference, amount
  with a blank as thousands separator).

**Not a renderer.** The library draws nothing: no QR code image, no Swiss cross,
no layout, no labels, no PDF. Every consumer renders the payment part itself and
only takes the payload and the print forms from here.

Requires PHP 8.2 with `ext-ctype` and `ext-mbstring`; there are no other runtime
dependencies.

Documentation
-------------

* [Documentation index](docs/index.md)
* [Change log](CHANGELOG.md)

License
-------

This library is released under the MIT license. See [LICENSE](LICENSE).
