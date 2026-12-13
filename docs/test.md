# Testing the library

The library ships a real test suite plus the usual static-analysis and code-style
tooling. All commands are exposed as Composer scripts, mirroring the other jonasarts
packages.

## Requirements

- PHP 8.3+ with the `ctype` and `mbstring` extensions
- for the tests also `bcmath` and `dom`: the differential test runs
  `sprain/swiss-qr-bill` (dev only), which needs them
- Composer

No external services are needed.

## Install the dev dependencies

From the library root:

```bash
composer install
```

This pulls in PHPUnit, PHPStan, Rector, PHP-CS-Fixer and the dependencies of the
differential test (see `require-dev`).

## Composer scripts

| Command | What it runs |
|---------|--------------|
| `composer test` | PHPUnit – **unit** suite (the only suite) |
| `composer phpstan` | Static analysis (`phpstan.dist.neon`) |
| `composer cs-check` | PHP-CS-Fixer dry-run (report only) |
| `composer cs` | PHP-CS-Fixer – apply fixes |
| `composer rector-check` | Rector dry-run (report only) |
| `composer rector` | Rector – apply changes |
| `composer fix` | Rector, then PHP-CS-Fixer – apply all cleanups |
| `composer check` | All local gates, report only (validate, normalize, cs, rector, phpstan, tests, audit) |
| `composer hooks` | Activate the repository's git hooks (`.githooks/`) |

CI only *reports* (dry-runs); it never pushes fixes back. Cleanups are applied and
reviewed locally:

```bash
composer fix      # Rector + PHP-CS-Fixer
git diff          # review the cleanups
composer check    # full local check before committing / tagging
```

`composer-require-checker check` and `composer-unused` are global tools and are run
separately (CI runs them too).

### Pre-commit hook

`.githooks/pre-commit` runs `cs-check`, `rector-check` and `phpstan` when a commit
touches PHP files, `composer.json` or `phpstan.dist.neon`, and aborts the commit if
anything needs cleaning. It never changes files itself: run `composer fix`, review with
`git diff`, stage and commit again. Activate it once per clone with `composer hooks`
(`git config core.hooksPath .githooks`).

## Test suite

### unit — `tests/Unit/`

The library has no container and no kernel, so there is only the `unit` suite. Besides
the tests per class it holds:

- **SIX samples** (`SixSamplesTest`): the example bills of IG 2.3 and 2.4, Annex A, are
  rebuilt in strict mode and compared byte for byte (sources in
  `tests/fixtures/six-samples/README.md`). The Creditor Reference of example 4 has wrong
  check digits in both IG versions; the strict mode rejects it.
- **Golden payloads** (`GoldenPayloadTest`, `tests/fixtures/golden`): the lenient
  payload stays bit for bit the one of `tcpdf2-bundle` 8.5.1.
- **Differential test** (`tests/Unit/Differential`, group `differential`): compares the
  strict payload with `sprain/swiss-qr-bill` (dev only) over a matrix of bills in CHF
  and EUR. Every difference and its IG citation:
  [Differences to sprain](06-differences-to-sprain.md).
- **Contract tests**: `PackageContractTest` (the runtime `require` is exactly `php`,
  `ext-ctype`, `ext-mbstring`), `ExceptionContractTest` (only the library's own
  exceptions are thrown) and `FinalityConventionTest` (every concrete class is final).
- **Locale independence** (`LocaleIndependenceTest`): the payload under a locale with a
  decimal comma. Locally it is skipped when no such locale is installed; in CI it fails
  instead, and CI generates `de_DE.UTF-8`.

```bash
composer test
# or
vendor/bin/phpunit --testsuite unit
```

Run or skip the differential test on its own:

```bash
vendor/bin/phpunit --group differential
vendor/bin/phpunit --exclude-group differential
```

## Strictness

`phpunit.dist.xml` sets `failOnWarning`, `failOnDeprecation` and `failOnRisky`, and
reports every error level (`error_reporting=-1`). PHPStan runs on level `max` over
`src/` and `tests/`, without a baseline, and checks the documented exceptions
(`@throws`).

## Continuous integration

`.github/workflows/ci.yml` runs the quality gates on PHP 8.4 (validate, normalize,
PHPStan, PHP-CS-Fixer, Rector, composer-require-checker, composer-unused, audit) and the
unit suite on PHP 8.3, 8.4 and 8.5 with the highest and the lowest dependencies. The
`bc` job compares the public API with the latest release tag
(`roave/backward-compatibility-check`) and fails on any break; while `CHANGELOG.md`
announces the next major (`Next release: 2.0.0`), it skips the comparison.
