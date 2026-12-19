# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.2] - 2026-12-19

### Changed

- `UPGRADE-1.0.md` is merged into `UPGRADE-2.0.md`: one guide, with a section for code
  that used the `tcpdf2-bundle` internals (now mapped straight to the 2.0 names, without
  1.x in between) and one for code on 1.x.

## [2.0.1] - 2026-12-14

### Fixed

- `Party\CountryCode` accepts exactly two ASCII letters (IG 2.3, 4.2.2, `Ctry`). It used
  `ctype_alpha()`, which follows `LC_CTYPE`: under PHP's default `C.UTF-8` on macOS it
  took "ê" (0xC3 0xAA) for two letters, so the lenient mode and `Payload::build()` wrote
  it into the `Ctry` line.
- An entered value quoted in an exception message or a violation's detail - currency,
  country code, reference, account - is cut to 40 characters ("..." after a longer one)
  and escaped: a character outside the QR-bill character set as `\u{XXXX}`, each byte
  that is not valid UTF-8 as `\xXX`, the backslash as `\\`. It was quoted as given, so
  a line break in it could forge a log entry, a value of megabytes made a message of
  megabytes, and markup reached a display that did not escape the detail.
- `Validation\Validator::field()`, `Validator::party()`, `Validator::bill()` and
  `Validation\Charset::isValid()` take time linear in the value's length at PCRE speed:
  a field of 8 MB is checked in milliseconds, not in about eight seconds, before its
  length is reported. The violations are unchanged.
- `UPGRADE-2.0.md` and the API reference stated that `InvalidQrBillException` extends
  `Exception\InvalidArgumentException`. It extends the SPL `\InvalidArgumentException`
  (as in 1.x) and implements `SwissQrBillException`; a
  `catch (Exception\InvalidArgumentException)` does not catch it.

### Changed

- `ext-ctype` is no longer required: the country code check was its only use. The
  runtime requirements are PHP 8.3 and `ext-mbstring`.

### Removed

- The development dependency on `sprain/swiss-qr-bill`: the differential test and the
  dev packages it needed (`sprain/swiss-qr-bill`, `endroid/qr-code`,
  `symfony/translation-contracts`); CI no longer installs `bcmath` and `dom`.
  `docs/06-differences-to-sprain.md` stays as the record of the comparison with
  sprain 5.5.1. The runtime requirements are unchanged.

## [2.0.0] - 2026-12-14

The upgrade steps are in [UPGRADE-2.0.md](UPGRADE-2.0.md).

### Changed (BC break)

- PHP 8.3 is the floor (was 8.2, which reaches its end of life on 31 December 2026).
  PHPUnit is `^12.0 || ^13.0`; Rector targets PHP 8.3 and PHPStan checks 8.3-8.5.
- The classes are grouped in sub-namespaces: `Reference\` (`QrReference`,
  `CreditorReference`, `ReferenceType`), `Account\` (`Iban`, `AccountRule`), `Party\`
  (`Party`, `AddressType`, `CountryCode`), `Validation\` (`Validator`, `Violation`,
  `Notice`, `Field`, `Charset`, `Text`) and, for the internal classes, `Internal\`
  (`Checksum`, `Iso3166`, `Deprecation`). `QrBill`, `Mode`, `Payload` and `Format`
  stay in the root namespace.
- `Exception\InvalidQrBill` is renamed to `Exception\InvalidQrBillException`, like the
  exceptions of every other jonasarts package. Its parents and interface are
  unchanged.
- The class constants are typed (PHP 8.3).

### Added

- `Reference\QrReference::checkDigit()`: the Modulo 10 recursive check digit of a digit
  string, the public replacement for the internal `Checksum::mod10Recursive()`.
- `Payload::assertAmount()` and `Payload::assertCurrency()` are public API (they were
  marked `@internal`).
- `SECURITY.md` (supported versions, how to report a vulnerability); it ships in the
  dist.
- A uniform file header in every PHP file, kept by PHP-CS-Fixer (`header_comment`).
- `FinalityConventionTest`: every concrete class in `src/` is final.

### Deprecated

- The removal of `Mode::LENIENT`, `Party::truncated()` and the address type K
  (`AddressType::COMBINED`, `Party::combined()`), announced for 2.0, is postponed to
  3.0, so that `tcpdf2-bundle` 8.x can move to 2.0 before its own 9.0 removes the
  lenient mode. The deprecation notices now say "removed in 3.0".

### Fixed

- No value that is not valid UTF-8 can break a line of the payload. In lenient mode
  (the default) and in `Payload::build()` such a value had only its C0 and DEL bytes
  replaced: its C1 characters, U+2028, U+2029 and an overlong line feed stayed in the
  payload, so a decoder that splits at Unicode line breaks or accepts overlong forms
  would have seen the elements shifted. Each invalid sequence is now written as `?`
  first, then every run of control characters as one blank (IG 2.3, 4.1.1; 4.1.4).
  Should the expression fail, the control characters are still replaced one by one
  instead of the value being written as it was. Strict mode rejects such values, so its
  payloads are unchanged.
- In strict mode a Creditor Reference is encoded and printed in upper case:
  `rf18 5390 0754 7034` became `rf18539007547034` and is now `RF18539007547034`
  (ISO 11649; IG 2.3, 4.2.2, `Ref`), as the IBAN is already. Lenient mode keeps it as
  given. Documented as difference D12 to sprain/swiss-qr-bill, which writes it as
  entered.
- `Validator::field()`, `Validator::party()`, `Validator::bill()` and
  `Charset::isValid()` check a value within memory in proportion to its size. They
  split it into one string per character first, about twenty times its size, before
  its length was checked: a form field of a few megabytes exhausted the memory limit,
  a fatal error instead of a `too_long` violation. Positions, counts and messages are
  unchanged.

### Changed

- PHPStan checks the error surface: every method documents, with `@throws`, the
  `SwissQrBillException`s it throws (`missingCheckedExceptionInThrows`,
  `tooWideThrowType`). No method's behaviour changed; the five calls whose
  exception cannot occur (a checksum or `Iban::fromString()` after the input was
  checked) are listed with the reason in `phpstan.dist.neon`.
- House format of the jonasarts packages: the documentation is split into numbered
  topics (`docs/01-install.md` to `docs/07-ig-2.4-delta.md`, `docs/test.md`), the
  README keeps only the overview, `UPGRADE.md` is now `UPGRADE-1.0.md`, and every
  Markdown heading uses `#`. CI checks out without persisted credentials and pins
  Composer to an exact version; Renovate keeps the CI tool versions current. A CI job
  checks backward compatibility against the latest release tag
  (`roave/backward-compatibility-check`; skipped while this section announces 2.0.0).
  `.editorconfig`, `.gitignore` and `renovate.json` match the registry2 template.
- Tests: the encoded amount at the edges of the range, `QrBill::hasAmount()` and
  `amountPrinted` of an open bill, the printed address lines of both address types, and
  the ISO 3166-1 list against the country list of `symfony/intl` (already a dev
  dependency) instead of against itself.

## [1.0.1] - 2026-12-13

### Fixed

- The amount (`Amt`) no longer depends on the process locale. It was formatted with
  `sprintf('%0.2f')`, which follows `LC_NUMERIC`: under a German or French locale (such
  as `de_DE` or `fr_CH`) even a strict bill encoded `1997,00`, an invalid payload, while
  it printed `1 997.00`. It is now computed in whole centimes (IG 2.3, 4.2.2, `Amt`). CI
  runs the test suite with a locale with a decimal comma installed.
- A reference that is not valid UTF-8 is rejected in strict mode as `reference`. It was
  detected as `NON`, so the bill passed without its reference and on the plain IBAN
  instead of the QR-IBAN. `ReferenceType::normalize()` now returns such a value as given.
- No value can break a line of the payload any more. In lenient mode (the default) and
  in `Payload::build()` a line break in a value was written as given and shifted every
  element after it: a creditor name could change the encoded amount away from the
  printed one, a debtor name could replace the reference. Each run of control
  characters (C0, DEL, C1, U+2028, U+2029) is now written as one blank (IG 2.3, 4.1.4;
  4.1.1). Strict mode rejected these values already, so its payloads are unchanged.

## [1.0.0] - 2026-12-12

### Added

- Differential test against sprain/swiss-qr-bill 5.5 (QB.6):
  `tests/Unit/Differential/PayloadDifferentialTest.php`, PHPUnit group `differential`,
  part of `composer test`. 84 bills in strict mode: 50 that both libraries build (CHF
  with QRR, SCOR and NON, open amount, 0.01 and 999 999 999.99, with and without
  debtor, empty and 140-character message, addresses with and without street and
  building number, umlauts and Latin Extended-A; EUR with SCOR and NON, with and
  without debtor and message) and 34 that the strict mode rejects, each recording what
  sprain does. The payloads are compared after normalising the line separator only.
  The 11 deliberate differences (D1-D11) are documented with their IG citations in
  `docs/differences-to-sprain.md`; a test keeps that document and the matrix in step.
- The example bills of IG 2.3 and 2.4, Annex A (Tables 17-22), transcribed into
  `tests/fixtures/six-samples/` with source and date, and rebuilt in strict mode
  byte for byte (examples 1, 3, 5, 6; example 2 up to the trailer, as billing
  information and alternative procedures are out of scope). The Creditor Reference
  of example 4, `RF720191230100405JSH0438`, has wrong check digits in both IG
  versions: the strict mode rejects it, and every other element matches.
- `UPGRADE.md` for code that used the internal classes of `tcpdf2-bundle` 8.5.1.
- README: installation, a strict example (invoicing application, CHF and EUR), a
  lenient example (legacy PDF bundle), the violation codes, the normative basis
  (IG 2.3, IG 2.4 delta) and the scope.

### Changed

- The public API is stable from 1.0.0 on (SemVer). Lenient mode, `Party::truncated()`
  and address type K stay deprecated and are removed in 2.0.
- Development only, the runtime requirements are unchanged (`php`, `ext-ctype`,
  `ext-mbstring`): `require-dev` adds `sprain/swiss-qr-bill` `^5.5` and raises the
  lowest versions of three of its dependencies, `endroid/qr-code` `^6.0`,
  `symfony/intl` `^6.4.3 || ^7.0 || ^8.0` and `symfony/translation-contracts`
  `^3.5`. Older ones trigger PHP 8.4 deprecations in the lowest-dependency CI jobs.
  CI installs `bcmath` and `dom` for sprain.

## [0.3.0] - 2026-12-12

### Changed

- Bills in EUR are accepted: the currency may be `CHF` or `EUR` (IG 2.3, 4.2.2,
  `Ccy`), in `QrBill::create()`, `Payload::build()` and `Validator::bill()`;
  `Payload::CURRENCIES` lists both, `Payload::CURRENCY` stays the default `CHF`. The
  `currency` violation now means "neither CHF nor EUR".

### Added

- Strict mode: a QR reference in EUR is reported as `reference` - the QR reference
  and the QR-IBAN are for CHF only (IG 2.4, 2.10, 2.12.1, 4.2.2 `Ref`).
- `Validator::notices(Party $debtor, ?string $reference, ?string $subject, string
  $currency)` and `Notice` (`field`, `code`, `detail`, `norm`): hints about valid
  bills in EUR whose data may not reach the creditor once EUR is settled as SEPA
  Credit Transfer - `eur_debtor_address` (IG 2.4, 4.2.2 `UltmtDbtr`, 5.1.4) and
  `eur_message_with_reference` (4.2.2 `Ustrd`, 4.3.3). Never a breach; the strict mode
  ignores them, the application's UI decides whether to show them.

## [0.2.0] - 2026-12-12

### Added

- Strict mode (QB.5, E-QB4): `Mode::STRICT`. `QrBill::create(..., Mode::STRICT)`
  changes no data and either returns a bill whose payload is valid by IG 2.3 or throws
  `Exception\InvalidQrBill` with the full list of violations (`violations`).
- `Validator`: `bill()` (the arguments of `QrBill::create()`), `party()` and
  `field(Field, string)` return `list<Violation>` without throwing - for data entry
  (OQ-QB1: FR-CON BR-2a, FR-MDM FR-9j) and before issuing (FR-INV BR-15). Violation
  codes: `charset`, `line_break`, `too_long`, `required`, `address_type`, `country`,
  `amount`, `currency`, `reference`, `account` (constants on `Violation`). Party fields
  are reported as `creditor.<field>` / `debtor.<field>`; a debtor is checked only if
  it is not empty.
- `Field` enum (`NAME`, `STREET`, `BUILDING_NUMBER`, `POSTAL_CODE`, `CITY`, `COUNTRY`,
  `MESSAGE`) with `maxLength()` (70/70/16/16/35/-/140, in characters) and
  `isRequired()`.
- `Charset` (IG 2.3, 4.1.1, verified against the IG text): Basic Latin
  U+0020-U+007E, Latin-1 Supplement U+00A0-U+00FF, Latin Extended-A U+0100-U+017F,
  Ș ș Ț ț U+0218-U+021B and € U+20AC, UTF-8 only.
- `Text::normalize()`: CR, LF and TAB to a blank, runs of blanks collapsed, blanks
  trimmed - for the caller at data entry; the strict mode does not call it.
- ISO 3166-1 alpha-2 list in `resources/iso-3166-1-alpha-2.php` (249 officially
  assigned codes, from the IANA tz database 2026f, generated 2026-12-12); the strict
  mode accepts only these, upper case.
- `Violation::$position`: the 1-based character position of the first offending
  character (`charset`, `line_break`, `too_long`), null otherwise.
- `Party::isEmpty()`: no name and no address line.
- `docs/ig-2.4-delta.md`: every change of IG 2.4 against 2.3 - none requires a change
  for CHF bills.
- `Iban`: the QR-bill account. `Iban::fromString()` removes whitespace, upper-cases
  and accepts only CH and LI IBANs of 21 characters (IG 2.3, 4.2.2, `IBAN`) with
  two check digits, a five-digit IID and a 12-character account number
  (ISO 13616) whose check digits are 02-98 and leave the remainder 1 modulo 97
  (FR-MDM FR-9a); `Iban::isValid()` for form validation; `toString()`, `format()`
  (groups of four) and `isQrIban()` (IID 30000-31999, FR-MDM FR-9b). The modulo 97
  is the shared `Checksum::mod97()`.
- `AccountRule::check(Iban, ReferenceType): ?Violation`: QRR needs a QR-IBAN, SCOR
  and NON a plain IBAN (IG 2.3, 4.2.2, `Tp`; 2.12.2; FR-MDM BR-3, FR-9b).
- `Violation` (`field`, `code`, `detail`): one breach of a rule, reported instead of
  thrown; the account rule reports field and code `account`.
- `ReferenceType::requiresQrIban()`. `QrBill::create()` stays lenient: it still
  picks the QR-IBAN or the IBAN by reference type and checks neither.
- `CreditorReference` (ISO 11649): `generate()` from a payload of 1-21 characters
  A-Z/0-9 (upper-cased) with the ISO 7064 MOD 97-10 check digits, `isValid()`
  (whitespace and case ignored, 5-25 characters, check digits 02-98, remainder 1),
  `normalize()` and `format()` (groups of four).
- `QrReference::isValid()` (27 digits, Modulo 10 recursive check digit, not zeros
  only) and `QrReference::normalize()` (whitespace removed): a finished reference can
  now be checked instead of taken on trust.
- `Checksum::mod97()` (internal): the string modulo 97 of ISO 7064 MOD 97-10,
  without bcmath, for the Creditor Reference and the IBAN.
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

- Strict mode encodes an empty debtor as an empty ultimate-debtor group (IG 2.3,
  4.1.5); the lenient mode keeps writing its address type `S` and country `CH`, as
  `tcpdf2-bundle` 8.5.1 did. The lenient payload is unchanged.
- `Mode::cases()` is now `[LENIENT, STRICT]`; `LENIENT` stays the default until 2.0.
- `QrReference::generate()` takes `(string $payload, string $prefix = '')` instead of
  the bundle's `(?string $bankingCustomerIdentification, string $referenceNumber)`:
  prefix (FR-MDM BR-3) and payload are left-padded together to 26 digits
  (FR-INV BR-15). The former "exactly six digits customer identification" rule is not
  part of the library and stays in `tcpdf2-bundle`'s deprecated `BankingUtils`. A
  reference of zeros only is now rejected.

### Deprecated

- The lenient mode (E-QB4): `Mode::LENIENT`, `Party::truncated()` and the address
  type K (`AddressType::COMBINED`, `Party::combined()`), "since 1.0, removed in 2.0 -
  use Mode::STRICT". Each use raises a silenced `E_USER_DEPRECATED` (Symfony
  convention, no `symfony/deprecation-contracts`): `QrBill::create()` in lenient mode,
  including the default, once, plus once for type K; `Party::truncated()`,
  `Party::combined()` and `Payload::build()` with type K once per call.
