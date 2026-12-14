# CLAUDE.md — rules for AI changes to this library

This is `jonasarts/swiss-qr-bill`, an engine-free PHP **library** for the Swiss
QR-bill: SPC payload, QR Reference and Creditor Reference, IBAN/QR-IBAN checks,
character set and field lengths, print forms. **`registry2-bundle` is the
canonical template** for all jonasarts packages; keep this library aligned
(checked by `registry2-bundle/tools/drift-lint.sh`). It is **a library, not a
bundle**: its deviations from the template are listed in `CONTRIBUTING.md`.
This file and `CONTRIBUTING.md` are `export-ignore`d.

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

- Never add a runtime dependency. `require` is exactly `php` and
  `ext-mbstring` (`PackageContractTest` guards it; `ext-ctype` was dropped in 2.0.1). No Symfony, no
  `symfony/validator`, no `bcmath`, no ISO 11649 or IBAN package — Mod-97 and
  Mod-10 are implemented here.
- Never add Symfony integration: no `AbstractBundle`, no DI extension, no
  services configuration, no kernel.
- Never render: no QR code image, no Swiss cross, no layout, no labels, no PDF.
  Consumers draw the payment part themselves.
- **Never copy code from `sprain/swiss-qr-bill`, and never add it as a
  dependency** — not even in `require-dev` (the differential test was removed in
  2.0.1). Every rule is written anew from the IG and tested on its own.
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
- Sub-namespaces, one per topic: `Reference\`, `Account\`, `Party\`,
  `Validation\`, `Exception\`; `QrBill`, `Mode`, `Payload`, `Format` in the root.
  Helpers that are not public API go to `Internal\` (and carry `@internal`);
  never let a consumer depend on them - add a public method instead (as
  `QrReference::checkDigit()` for `Checksum::mod10Recursive()`).
- Every exception class and the base interface end in `Exception`
  (`InvalidQrBillException`, `SwissQrBillException`).
- **PHP floor: 8.3**, as the template. PHPUnit `^12.0 || ^13.0`, Rector targets
  `php83` and PHPStan checks `phpVersion` 80300-80500 — no `new Foo()->bar()`
  without parentheses (8.4), in `src/`, `tests/` or the tool configs. Rector skips
  `RenameMethodRector` in `tests/`: it would rewrite to PHPUnit-13-only API, which
  the PHPUnit 12 jobs on PHP 8.3 lack.
- Every PHP file starts with the shared file header (package name, copyright, MIT),
  kept by PHP-CS-Fixer's `header_comment`; `composer cs` adds it to new files.
- Docs: `docs/index.md`, numbered topics (contiguous: `01-install.md`,
  `02-basic-usage.md` … `07-ig-2.4-delta.md`) and `docs/test.md`; every heading
  in ATX (`#`). Upgrade guides are `UPGRADE-X.0.md` at the root (shipped, linked
  from README and `docs/index.md`). Changelog is the root `CHANGELOG.md` (Keep a
  Changelog + SemVer); top section is `Unreleased` until tagged.
- `SECURITY.md` (supported versions, reporting route) is user documentation:
  shipped in the dist, never `export-ignore`d.
- Class finality: every concrete class is `final` (value objects `final readonly`);
  `tests/Unit/FinalityConventionTest.php` sweeps `src/`.
- Deprecations: the lenient mode, `Party::truncated()` and address type K are
  deprecated since 1.0 and removed in **3.0** (postponed from 2.0 so that
  `tcpdf2-bundle` 8.x can use 2.0). Keep the notices in `Internal\Deprecation`
  and the docs in step with that.
- New dev/test/doc artifacts must be added to `.gitattributes` as `export-ignore`.
- CI: GitHub Actions are pinned to commit SHAs (`uses: owner/action@<sha> # vX.Y.Z`),
  CI tools to exact versions, Composer included (`tools: composer:X.Y.Z`, never
  `composer:v2`); Renovate keeps them current (`helpers:pinGitHubActionDigests`
  for actions, one regex `customManagers` entry per setup-php tool) with a 3-day
  `minimumReleaseAge` before auto-merge. Never switch back to floating tags.
- CI: the `bc` job (copied verbatim from registry2) runs
  `roave/backward-compatibility-check` against the latest `vX.Y.Z` tag and fails on
  any break; it skips while `CHANGELOG.md` announces a higher major
  (`Next release: X.0.0`, as now for 2.0.0). Remove that line when the section is
  released. Never silence a finding otherwise: restore compatibility or plan the
  major.
- `.editorconfig`, `.gitignore`, `renovate.json`, `.claude/settings.json` and
  `.githooks/pre-commit` are byte-identical to registry2's copies (drift-lint);
  change them there first.
- CI: every `actions/checkout` step has `with: { persist-credentials: false }`
  (`composer update` runs third-party plugin code after the checkout; it must
  not find the `GITHUB_TOKEN` in `.git/config`).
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

## Drift

When changing a shared convention, update the registry2 template first, then this
library, and confirm with `registry2-bundle/tools/drift-lint.sh`.
