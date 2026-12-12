# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `CreditorReference` (ISO 11649): `generate()` from a payload of 1-21 characters
  A-Z/0-9 (upper-cased) with the ISO 7064 MOD 97-10 check digits, `isValid()`
  (whitespace and case ignored, 5-25 characters, check digits 02-98, remainder 1),
  `normalize()` and `format()` (groups of four).
- `QrReference::isValid()` (27 digits, Modulo 10 recursive check digit, not zeros
  only) and `QrReference::normalize()` (whitespace removed): a finished reference can
  now be checked instead of taken on trust.
- `Checksum::mod97()` (internal): the string modulo 97 of ISO 7064 MOD 97-10,
  without bcmath, for the Creditor Reference and later the IBAN.
- Core moved from tcpdf2-bundle 8.5.1: the SPC payload, the bill with its print
  forms, the parties, the reference type and the QR reference generator, under new
  names (`EsrMode` → `AddressType`, `EsrParty` → `Party`, `EsrBill` → `QrBill`,
  `QrPayload` → `Payload`, `ReferenceType`, the `Address` DTO's country check →
  `CountryCode`, `BankingUtils::modulo10()` → `Checksum::mod10Recursive()` (internal),
  `breakStringIntoBlocks()` → `Format::blocks()`, `generateESRReferenceNumber()` →
  `QrReference::generate()`). The behaviour is the bundle's, bit for bit - same
  payload bytes, print forms and exception messages; this is the lenient mode
  (the QR reference generator since changed, see below).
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

### Changed

- `QrReference::generate()` takes `(string $payload, string $prefix = '')` instead of
  the bundle's `(?string $bankingCustomerIdentification, string $referenceNumber)`:
  prefix (FR-MDM BR-3) and payload are left-padded together to 26 digits
  (FR-INV BR-15). The former "exactly six digits customer identification" rule is not
  part of the library and stays in `tcpdf2-bundle`'s deprecated `BankingUtils`. A
  reference of zeros only is now rejected.
