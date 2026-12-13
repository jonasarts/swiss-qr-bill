# Contributing

This library follows the shared jonasarts package conventions. Its tooling is
taken from `tcpdf2-bundle` (whose template is `registry2-bundle`), adapted for a
**library**: no Symfony, no bundle class, no integration suite.

This file and `CLAUDE.md` are `export-ignore`d — they live in the repository, not
in the Composer dist.

## Requirements

- PHP 8.2+ with the `ctype` and `mbstring` extensions. PHPUnit therefore also
  allows 11, the newest on PHP 8.2
- For the tests also `bcmath` and `dom`: the differential test runs
  `sprain/swiss-qr-bill` (dev only), which needs them
- Composer 2

No external services are needed for the test suite.

## Local workflow

```bash
composer install
composer hooks                  # once per clone: activate .githooks/pre-commit
composer cs-check               # PHP-CS-Fixer (report)
composer rector-check           # Rector (report)
composer phpstan                # PHPStan
composer test                   # unit suite
```

Apply all autofixes with `composer fix` (Rector, then PHP-CS-Fixer; or
individually with `composer rector` / `composer cs`), review them with
`git diff`, and run `composer check` before committing. CI only reports — it
never pushes fixes back. The pre-commit hook (`.githooks/pre-commit`) blocks
commits that fail `cs-check`, `rector-check` or `phpstan`. Always run
`composer normalize` after editing `composer.json`.

## Gold standard

- **composer.json**: no `version` field; `type: "library"`,
  `minimum-stability: "stable"`, `prefer-stable: true`,
  `config.sort-packages: true`. `require` lists exactly `php`, `ext-ctype` and
  `ext-mbstring` — `tests/Unit/PackageContractTest.php` fails on anything else.
  Dev tooling: PHPUnit `^11.0 || ^12.0 || ^13.0` (see Requirements),
  php-cs-fixer `^3.95`, phpstan `^2.0`, rector `^2.0`, composer-normalize;
  `sprain/swiss-qr-bill` `^5.5` for the differential test, with raised floors for
  `endroid/qr-code`, `symfony/intl` and `symfony/translation-contracts` - their
  older releases trigger PHP 8.4 deprecations under `--prefer-lowest`, which
  `failOnDeprecation` turns red. `symfony/intl` is also the independent source
  `Iso3166Test` checks the country list against. Never copy code from sprain.
  Field order/format is owned by `composer normalize`; the package must pass
  `composer validate --strict` and `composer normalize --dry-run`.
- **Layout**: library code in `src/` (`jonasarts\SwissQrBill\`), tests in
  `tests/` (lowercase, `jonasarts\SwissQrBill\Tests\`); PHPUnit config
  `phpunit.dist.xml` with the single suite `unit` (`tests/Unit`).
  `phpunit.dist.xml` sets `failOnWarning`, `failOnDeprecation` and `failOnRisky`
  — and no `ignoreIndirectDeprecations`. The differential test lives in
  `tests/Unit/Differential` (group `differential`); every difference to sprain
  it asserts is described in `docs/differences-to-sprain.md`.
- **PHPStan** runs at level `max` over `src/` and `tests/`, without a baseline.
- **Scripts**: `cs`, `cs-check`, `rector`, `rector-check`, `phpstan`,
  `test` (= `phpunit --testsuite unit`), `fix`, `check` and `hooks`.
- **Docs**: `docs/index.md`; changelog is the root `CHANGELOG.md`
  (Keep a Changelog + SemVer).
- **Dist hygiene**: dev/test/doc/CI/tooling files are kept out of the dist via
  `.gitattributes export-ignore`. `composer.lock` is git-ignored.

## CI gates

`.github/workflows/ci.yml` enforces on every push/PR, in a static job on PHP 8.4:
`composer validate --strict`, `composer normalize --dry-run`, `phpstan`,
`cs-check`, `rector-check`, `composer-require-checker check`, `composer-unused`
and `composer audit`; and the unit suite on a PHP 8.2-8.5 × highest/lowest
matrix.

GitHub Actions are pinned to commit SHAs (version in a trailing comment) and the
CI tools to exact versions; Renovate (`helpers:pinGitHubActionDigests`) keeps
the pins current and waits 3 days (`minimumReleaseAge`) before it auto-merges an
update.

## Releasing

1. Move the `CHANGELOG.md` `Unreleased` section to the new version.
2. Ensure CI is green.
3. For a new major, check backward compatibility and bump SemVer accordingly.
4. Create the annotated tag on the release commit and push it; Packagist syncs
   via webhook. No GitHub release is created — the tag and `CHANGELOG.md` are
   the release record:
   `git tag -a vX.Y.Z -m "Release X.Y.Z" <commit> && git push origin vX.Y.Z`
5. Spot-check `composer archive` — no `tests/`, `docs/`, CI/tooling configs,
   `CONTRIBUTING.md` or `CLAUDE.md`.
