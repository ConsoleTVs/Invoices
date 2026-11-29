# Changelog

## [2.0.0] - 2026-11-29

Breaking release.

See [UPGRADE.md](UPGRADE.md) for every change with before and after code.

#### Changed

* Requires PHP ^8.4, Laravel 12 or 13 and `nesbot/carbon` ^3.15. Laravel 10 and 11 and PHP 8.1 to 8.3 stay on 1.x.
* Moved to `src/`. The main class is `ConsoleTVs\Invoices\Invoice`; `ConsoleTVs\Invoices\Classes\Invoice` remains as a
  deprecated `class_alias`. Config is `config/invoices.php`, views are `resources/views`, currencies are
  `resources/currencies.json`.
* Fully typed (`declare(strict_types=1)`, native types, `#[\Override]`). Invoice state uses `protected(set)` properties:
  readable by templates, writable only through fluent setters.
* The API is camelCase: `dueDate()`, `withPagination()`, `duplicateHeader()`, `taxRates()`, and so on. The snake_case
  methods are removed. `quantity` replaces `amount` / `ammount`.
* Money lives in `Support\Money` and is string based end to end; formatting no longer goes through floats, so large
  amounts keep every digit. Public `lineTotal()`, `subtotal()`, `tax()`, `taxTotal()`, `total()`, `format()`.
* `PdfRenderer` (container bound, configured from `invoices.pdf.*`) replaces the static `PDF::generate()`. PHP
  execution stays off and TLS stays verified.
* The default `tax_rates` config is an empty list; the blank placeholder rate of 1.x configs is ignored.
* The default template uses the new API and prints an item description when there is one.

* `download()` and `show()` return an `Illuminate\Http\Response` instead of streaming to the output; `stream()` is an
  alias. The name is optional and `.pdf` is appended.
* The default font is `Helvetica` instead of `DejaVu Sans` (much smaller PDFs). Non-Latin scripts need `font('DejaVu Sans')`.
* The default template is translated and prints dates and, with `ext-intl`, amounts in the invoice locale. `Invoice::$name`
  is nullable (use `heading()`), `Party::lines()` takes the id label.
* Percentage taxes are calculated on the tax base (subtotal minus discounts plus taxable fees).
* Requires `illuminate/contracts`, `illuminate/http` and `illuminate/translation`; suggests `ext-intl` and `illuminate/mail`.

#### Added

* Laravel integration: the invoice is `Responsable`, `Htmlable` (`toHtml()`) and `Attachable` (`->attach($invoice)` in
  Mailables and notifications); `filename()`.
* Translations for English, Spanish, Catalan, French, German, Italian, Portuguese and Dutch, the `invoices-translations`
  publish tag and `locale()`.
* Locale aware currency formatting (`money()`, `Number::currency()` with an exact fallback beyond float precision) and dates.
* `font()` and the `font` config key; `direction()` and automatic right to left layout for `ar`, `fa`, `he`, `ur`.
* `discount()` and `fee()` (taxable or not) with `discountTotal()`, `feeTotal()` and `taxBase()`.
* Document types (`Invoice::quote()`, `receipt()` ("Payment date", no due date), `creditNote()`, `proforma()`, `type()`) and status stamps
  (`stamp()`, `paid()`, `void()`).
* Exceptions `InvalidDirection`, `InvalidFont` and `InvalidAdjustment`.

* `Item`, `TaxRate` and `Party` value objects (with `fromArray()` factories, so arrays keep working); `TaxType`,
  `Orientation` and `Paper` enums.
* `addItems()`, `output()`, `logo($url, $height)`, `Party` `email` and `extra` lines, item `description`.
* `ConsoleTVs\Invoices\Facades\Invoice` facade (no global alias), `InvoiceFactory`, `Macroable`, `Conditionable` and `Tappable`.
* Publish tags `invoices-config` and `invoices-views` (`invoices` still publishes both).
* Specific exceptions under `Exceptions\`, all `InvalidArgumentException`s.
* PHPStan level 9 (Larastan) and Pint, run in CI; CI on PHP 8.4 to 8.6 with Laravel 12 and 13.
* `UPGRADE.md`, `AGENTS.md`, `CONTRIBUTING.md`, issue and pull request templates.

#### Removed

* The stale `docs/1/readme.md`.

* The snake_case methods, `formatCurrency()`, `detailLines()`, `isPlaceholderTaxRate()`, `Classes\PDF` and
  `Traits\Setters`.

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
