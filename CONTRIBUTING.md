# Contributing

This library follows the shared jonasarts package conventions. The **gold standard**
lives in one place, the `CONTRIBUTING.md` of
[registry2-bundle](https://github.com/jonasarts/registry2-bundle/blob/main/CONTRIBUTING.md#gold-standard-all-active-bundles),
and `registry2-bundle/tools/drift-lint.sh` checks every package against it. This file
lists only what is specific to this package and where it deviates, because it is a
**library**, not a Symfony bundle.

This file and `CLAUDE.md` are `export-ignore`d — they live in the repository, not in the
Composer dist.

## Requirements

- PHP 8.3+ with the `ctype` and `mbstring` extensions
- for the tests also `bcmath` and `dom`: the differential test runs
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

Apply all autofixes with `composer fix` (Rector, then PHP-CS-Fixer; or individually with
`composer rector` / `composer cs`), review them with `git diff`, and run
`composer check` before committing. CI only reports — it never pushes fixes back. The
pre-commit hook (`.githooks/pre-commit`) blocks commits that fail `cs-check`,
`rector-check` or `phpstan`. Always run `composer normalize` after editing
`composer.json`. Details: [docs/test.md](docs/test.md).

## Deviations from the gold standard

- **composer.json**: `type: "library"`. `require` lists exactly `php`, `ext-ctype` and
  `ext-mbstring`; `tests/Unit/PackageContractTest.php` fails on anything else. No
  Symfony component at runtime, so no `symfony/yaml` and no `composer-unused.php`.
  `require-dev` additionally holds `sprain/swiss-qr-bill` `^5.5` for the differential
  test, with raised floors for `endroid/qr-code`, `symfony/intl` and
  `symfony/translation-contracts` - their older releases trigger PHP 8.4 deprecations
  under `--prefer-lowest`, which `failOnDeprecation` turns red. `symfony/intl` is also
  the independent source `Iso3166Test` checks the country list against. Never copy code
  from sprain.
- **Layout**: no bundle class, no `config/`, no test kernel and no `integration` suite;
  the only suite is `unit` (`tests/Unit`). The library code is grouped in
  sub-namespaces (`Reference\`, `Account\`, `Party\`, `Validation\`, `Internal\`,
  `Exception\`); classes in `Internal\` are not public API. The ISO 3166-1 list is the
  data file `resources/iso-3166-1-alpha-2.php` (shipped). The differential test lives in
  `tests/Unit/Differential` (group `differential`); every difference to sprain it
  asserts is described in `docs/06-differences-to-sprain.md`.
- **Docs**: no configuration, so `docs/02-basic-usage.md` follows `01-install.md`;
  further topics up to `docs/07-ig-2.4-delta.md`, plus `docs/test.md`. Upgrade guides:
  `UPGRADE-1.0.md` (from the `tcpdf2-bundle` internals) and `UPGRADE-2.0.md`.
- **CI**: one test job (the unit suite), no services. The tests job generates the
  `de_DE.UTF-8` locale for `LocaleIndependenceTest`, and the jobs install `bcmath` and
  `dom` for the differential test. The package has no runtime dependencies, so the
  lowest-deps jobs run on every PHP version without exclusions.

## Releasing

As in the gold standard: move the `CHANGELOG.md` `Unreleased` section to the new
version (for 2.0.0 also drop the `Next release: 2.0.0` line, which keeps the CI's
backward-compatibility job from comparing against 1.x), make sure CI is green, then
create and push the annotated tag (no GitHub release):
`git tag -a vX.Y.Z -m "Release X.Y.Z" <commit> && git push origin vX.Y.Z`. Spot-check
`composer archive` — no `tests/`, `docs/`, CI/tooling configs, `CONTRIBUTING.md` or
`CLAUDE.md`.
