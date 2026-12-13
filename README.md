# swiss-qr-bill

An engine-free PHP library for the Swiss QR-bill (QR-Rechnung, QR-facture), for bills
in CHF and EUR: SPC payload, QR Reference and Creditor Reference, IBAN/QR-IBAN checks,
character set and field lengths, print forms. It follows the SIX *Swiss Implementation
Guidelines QR-bill* (IG), renders nothing, and is the single source of the QR-bill rules
for [jonasarts/tcpdf2-bundle](https://github.com/jonasarts/tcpdf2-bundle) and other
applications.

[![Latest Stable Version](https://poser.pugx.org/jonasarts/swiss-qr-bill/v)](https://packagist.org/packages/jonasarts/swiss-qr-bill)
[![Total Downloads](https://poser.pugx.org/jonasarts/swiss-qr-bill/downloads)](https://packagist.org/packages/jonasarts/swiss-qr-bill)
[![License](https://poser.pugx.org/jonasarts/swiss-qr-bill/license)](https://packagist.org/packages/jonasarts/swiss-qr-bill)
[![CI](https://github.com/jonasarts/swiss-qr-bill/actions/workflows/ci.yml/badge.svg)](https://github.com/jonasarts/swiss-qr-bill/actions/workflows/ci.yml)

Requires PHP 8.3+ with the `ctype` and `mbstring` extensions; no other runtime
dependencies.

## Installation

All installation instructions are in the [documentation](docs/index.md).

## Documentation

* [Documentation index](docs/index.md)
* [Upgrade from 1.x to 2.0](UPGRADE-2.0.md)
* [Upgrade from the tcpdf2-bundle internals to 1.0](UPGRADE-1.0.md)
* [Change log](CHANGELOG.md)

## License

This library is released under the MIT license. See [LICENSE](LICENSE).
