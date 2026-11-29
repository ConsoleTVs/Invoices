# Changelog

## 1.9.0 - 2026-11-29

Backward compatible: same namespace, public methods, template variables and config keys.

### Security

* Require `dompdf/dompdf` ^3.1.6 (all older releases have known CVEs: chroot bypass, SVG local file read, DoS).
* dompdf PHP execution (`isPhpEnabled`) is off; the inline `<script type="text/php">` and the `$GLOBALS['with_pagination']`
  hack are gone. Page numbers are drawn after rendering. A published template that still has the script keeps
  working, but the script is ignored.
* TLS verification is no longer disabled.
* New config `pdf.remote_enabled` (default `true`), `pdf.allowed_remote_hosts` (default `null`) and `pdf.chroot`
  (default `public_path()` and `storage_path('app')`). Files outside the chroot are not readable by dompdf anymore.
* The default logo (an imgur URL) is now `null`; the template omits the image when there is no logo.
* Added `SECURITY.md`.

### Fixed

* Laravel 11+/Carbon 3 crash: `formatLocalized()` replaced by `isoFormat()` with the new `date_format` config.
  Templates published from 1.x that call `formatLocalized()` must be updated (or re-published).
* PHP 8.4 implicit nullable deprecations. `date()` and `due_date()` accept any `DateTimeInterface`.
* The default `due_date` config is the relative string `+3 months`, resolved per invoice instead of being frozen
  by `config:cache`.
* Money math is done with bcmath strings only and rounded half-up at defined points, so line totals, subtotal, taxes
  and total always add up. Non numeric prices/amounts (`'8,333.325'`) throw `InvalidArgumentException`.
* `formatCurrency()` caches Currencies.json and throws `InvalidArgumentException` for unknown currencies.
* `shouldDisplayImageColumn()` returns a bool.
* Item images are no longer fetched from the app over HTTP: relative paths resolve to a file in `public_path()`.
* `save()` uses the `Storage` facade, accepts a disk (`save($name, $disk)`) and returns the result of `put()`.
* The item quantity key is `amount` (typo `ammount` kept as an alias key, fixes #77).
* Item prices are formatted with the invoice decimals.
* `decimals()` called after `addItem()` recomputes the stored line totals.

### Added

* `paper($size, $orientation)` and the `paper` / `orientation` config keys.
* `taxRates(array)`, `taxRate($name, $tax, $type)` and the `tax_rates()` alias. `taxRate()` drops the config placeholder rate (empty name, 0 tax), and the default template no longer prints a blank 0.00 tax row for it.
* Empty lines in the business/customer panels, the `ID:` label and the item ID column (when no item has an id) are hidden.
* `date_format` config, README sections for publishing, saving, paper, tax rates and security.
* Pest + Testbench test suite and a GitHub Actions matrix (PHP 8.1-8.5, Laravel 10-13).

### Requirements

PHP ^8.1, Laravel 10-13 (`illuminate/*` ^10 to ^13), `nesbot/carbon` ^2.72|^3.0. Support for Laravel 5-9 is dropped.
