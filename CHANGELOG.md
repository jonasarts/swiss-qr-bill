# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Core moved from tcpdf2-bundle 8.5.1: the SPC payload, the bill with its print
  forms, the parties, the reference type and the QR reference generator, under new
  names (`EsrMode` → `AddressType`, `EsrParty` → `Party`, `EsrBill` → `QrBill`,
  `QrPayload` → `Payload`, `ReferenceType`, the `Address` DTO's country check →
  `CountryCode`, `BankingUtils::modulo10()` → `Checksum::mod10Recursive()` (internal),
  `breakStringIntoBlocks()` → `Format::blocks()`, `generateESRReferenceNumber()` →
  `QrReference::generate()`). The behaviour is the bundle's, bit for bit - same
  payload bytes, print forms and exception messages; this is the lenient mode.
- `Mode` with the single case `LENIENT`; `QrBill::create()` takes it, defaulting to
  `LENIENT`.
- The currency is a parameter of `QrBill::create()` and `Payload::build()`
  (default `CHF`); any other value is rejected, as only CHF is supported so far.
- `Party::structured()` and `Party::combined()` build a party of one address type and
  check its country code.
- All exceptions implement `Exception\SwissQrBillException`; the library throws
  `Exception\InvalidArgumentException`, which extends the SPL
  `InvalidArgumentException` the bundle threw.
- CI: `composer-require-checker` 4.24.0 and `composer-unused` 0.9.6 in the static job.
- Repository skeleton: Composer metadata (`php >=8.2`, `ext-ctype`, `ext-mbstring`
  as the only runtime requirements), PHPStan, PHP-CS-Fixer, Rector, PHPUnit, git
  hooks and a CI matrix PHP 8.2-8.5 with lowest/highest dependencies. No library
  code yet.
