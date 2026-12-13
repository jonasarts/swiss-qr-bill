# CLAUDE.md — rules for AI changes to this library

This is `jonasarts/swiss-qr-bill`, an engine-free PHP **library** for the Swiss
QR-bill: SPC payload, QR Reference and Creditor Reference, IBAN/QR-IBAN checks,
character set and field lengths, print forms. Its tooling follows
`tcpdf2-bundle` (template: `registry2-bundle`), but it is **a library, not a
bundle**. This file and `CONTRIBUTING.md` are `export-ignore`d.

Rules come from the SIX *Swiss Implementation Guidelines QR-bill* (IG 2.3;
2.4 is valid from 14.11.2026 and has no technical change for CHF). The code
originates from `tcpdf2-bundle` 8.5.1 (`src/TCPDF/{Esr,Enum,Dto,Utils}`).

## Always

- After editing `composer.json`, run `composer normalize` and
  `composer validate --strict`. `composer normalize` owns field order/format.
- **Every rule in the code cites its norm**: the IG chapter and element
  (`IG 2.3, 4.2.2, Ref`) or, for a business rule, the specification it comes
  from (`FR-INV BR-15`). A rule without a citation is not done.
- `declare(strict_types=1)` in every PHP file. Value objects are
  `final readonly`; other classes `final` unless built for extension.
- Amounts are integers in centimes (Rappen) — never floats.
- Throw only the library's own exceptions, under one base interface; never
  `\Exception` itself.
- Error surface: PHPStan checks `@throws` (`exceptions.check.missingCheckedExceptionInThrows`
  and `tooWideThrowType: true`; `checkedExceptionClasses`: `SwissQrBillException`).
  Fix a finding by documenting the exception with `@throws`. Only a checked
  exception that cannot occur by construction (e.g. `Checksum::mod97()` after a
  pattern that admits only 0-9 A-Z) gets a scoped `ignoreErrors` entry
  (identifier `missingType.checkedException`, message, path) with the reason as
  a comment; tests are exempt as a whole (`path: tests/*`). A predicate
  (`isValid()`) never documents `@throws`: it answers, it does not throw.
- Code, identifiers, comments, docs, commits and error messages in English.
- New tests use PHPUnit attributes. Every new guard is seen failing once
  before it is merged. Where a rule holds over a range (character set, IID
  range, lengths), test it with a sweep, not with single examples.
- Before claiming done, all gates must pass: `composer check`
  (validate, normalize, cs-check, rector-check, phpstan, test, audit),
  `composer-require-checker check` and `composer-unused`.

## Never

- Never add a runtime dependency. `require` is exactly `php`, `ext-ctype`,
  `ext-mbstring` (`PackageContractTest` guards it). No Symfony, no
  `symfony/validator`, no `bcmath`, no ISO 11649 or IBAN package — Mod-97 and
  Mod-10 are implemented here.
- Never add Symfony integration: no `AbstractBundle`, no DI extension, no
  services configuration, no kernel.
- Never render: no QR code image, no Swiss cross, no layout, no labels, no PDF.
  Consumers draw the payment part themselves.
- **Never copy code from `sprain/swiss-qr-bill`.** It may only be a
  `require-dev` dependency of the differential test and be read for
  comparison; every rule is written anew from the IG.
- Never add a `version` field (Packagist uses the VCS tag).
- Never commit `composer.lock` (git-ignored; libraries don't ship a lock).
- Never rename the test dir away from lowercase `tests/`, or the config away from
  `phpunit.dist.xml`.
- Never add a PHPStan baseline or lower the level below `max`.
- Never weaken a CI gate to make it pass; fix the cause.

## Conventions

- Namespace `jonasarts\SwissQrBill\` → `src/`, tests
  `jonasarts\SwissQrBill\Tests\` → `tests/`. One test suite: `unit`
  (`tests/Unit`); `composer test` runs it.
- **PHP floor: 8.2.** PHPUnit stays at `^11.0 || ^12.0 || ^13.0` (11 is the
  newest on 8.2), Rector targets `php82` and PHPStan checks `phpVersion`
  80200-80500 — no typed class constants (8.3) and no `new Foo()->bar()`
  without parentheses (8.4), in `src/`, `tests/` or the tool configs.
- Docs: `docs/index.md`. Changelog is the root `CHANGELOG.md` (Keep a Changelog
  + SemVer); top section is `Unreleased` until tagged.
- New dev/test/doc artifacts must be added to `.gitattributes` as `export-ignore`.
- CI: GitHub Actions are pinned to commit SHAs (`uses: owner/action@<sha> # vX.Y.Z`),
  CI tools to exact versions; Renovate keeps them current with a 3-day
  `minimumReleaseAge` before auto-merge. Never switch back to floating tags.
- `phpunit.dist.xml` fails on warnings, deprecations and risky tests. Never relax
  that (e.g. `ignoreIndirectDeprecations` also hides deprecations of the
  library's own API).
- Local workflow: Composer scripts `fix` (Rector, then PHP-CS-Fixer), `check`
  (all local gates, report only) and `hooks` (`git config core.hooksPath
  .githooks`), plus the versioned, executable `.githooks/pre-commit` (POSIX sh)
  that runs cs-check, rector-check and phpstan for staged PHP / composer.json /
  phpstan.dist.neon changes, never modifies files, and aborts with
  "composer fix → git diff → commit again". `.githooks` is export-ignored.

## Releasing

- Release tags are always `vX.Y.Z` (annotated). Never create a bare `X.Y.Z` tag.
- Before tagging, run `git fetch --tags origin` and check both the remote tags
  and the Packagist version list: Packagist treats `X.Y.Z` and `vX.Y.Z` as the
  same version, so an existing tag in either form means the version is taken.
- Published stable versions are immutable on Packagist. Never move or re-create
  a published tag on a different commit; new code always gets a new version.
- Before tagging, move the `Unreleased` changelog section to `## [X.Y.Z] - <date>`
  and start a new, empty `## [Unreleased]` above it.
- A release is the pushed annotated tag only, with the message `Release X.Y.Z`
  (`git tag -a vX.Y.Z -m "Release X.Y.Z" <commit>`); Packagist syncs via webhook.
  No GitHub release is created.
