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

- PHP 8.3+ with the `mbstring` extension (and `ctype` for the tests)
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

- **composer.json**: `type: "library"`. `require` lists exactly `php` and
  `ext-mbstring`; `tests/Unit/PackageContractTest.php` fails on anything else. No
  Symfony component at runtime, so no `symfony/yaml` and no `composer-unused.php`.
  `require-dev` additionally holds `symfony/intl`, the independent source
  `Iso3166Test` checks the country list against. `sprain/swiss-qr-bill` is no
  dependency, not even in `require-dev`: the library does not depend on another QR-bill
  implementation, and no code is copied from one.
- **Layout**: no bundle class, no `config/`, no test kernel and no `integration` suite;
  the only suite is `unit` (`tests/Unit`). The library code is grouped in
  sub-namespaces (`Reference\`, `Account\`, `Party\`, `Validation\`, `Internal\`,
  `Exception\`); classes in `Internal\` are not public API. The ISO 3166-1 list is the
  data file `resources/iso-3166-1-alpha-2.php` (shipped).
- **Docs**: no configuration, so `docs/02-basic-usage.md` follows `01-install.md`;
  further topics up to `docs/07-ig-2.4-delta.md`, plus `docs/test.md`. Upgrade guide:
  `UPGRADE-2.0.md`, from 1.x and from the `tcpdf2-bundle` internals (the former
  `UPGRADE-1.0.md` is merged into it).
- **CI**: one test job (the unit suite), no services. The tests job generates the
  `de_DE.UTF-8` locale for `LocaleIndependenceTest`. The package has no runtime dependencies, so the
  lowest-deps jobs run on every PHP version without exclusions.

## Releasing

As in the gold standard: move the `CHANGELOG.md` `Unreleased` section to the new
version (for 2.0.0 also drop the `Next release: 2.0.0` line, which keeps the CI's
backward-compatibility job from comparing against 1.x), make sure CI is green, then
create and push the annotated tag (no GitHub release):
`git tag -a vX.Y.Z -m "Release X.Y.Z" <commit> && git push origin vX.Y.Z`. Spot-check
`composer archive` — no `tests/`, `docs/`, CI/tooling configs, `CONTRIBUTING.md` or
`CLAUDE.md`.
