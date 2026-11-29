# Contributing to Invoices

Thanks for helping. By taking part you agree to be respectful and constructive. Please report vulnerabilities
privately, as described in [SECURITY.md](SECURITY.md), and not in a public issue.

Open an issue (or a discussion in an existing one) before working on anything bigger than a fix, so the direction is
agreed before you write code.

## Branches

New features and fixes target `main` (the 2.x line). `main` is protected: a pull request and a green `ci-passed` check
are required. Backward-incompatible changes need a major version and an entry in [UPGRADE.md](UPGRADE.md).

## Development setup

You need PHP 8.4+ with `ext-bcmath` and Composer.

```bash
composer install
composer test         # Pest + Orchestra Testbench
composer analyse      # PHPStan level 9 (Larastan), no baseline
composer lint         # Pint, check only; `composer lint:fix` rewrites files
```

## Guidelines

- Add a test for every change, and a regression test for every bug fix. Money tests should include rounding edge cases.
- All amounts are decimal strings handled by `src/Support/Money.php`; never use floats for calculations.
- Do not enable dompdf's PHP execution or disable TLS verification; see "Security invariants" in
  [AGENTS.md](AGENTS.md).
- Document every symbol you add or change, and update the README for user-visible behaviour.
- Add an entry under `[Unreleased]` in [CHANGELOG.md](CHANGELOG.md).
