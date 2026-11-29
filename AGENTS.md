# AGENTS.md

`consoletvs/invoices` is a Laravel package that builds PDF invoices. You create an `Invoice` (`Invoice::make()`), chain
fluent setters (`customer()`, `addItem()`, `taxRate()`, ...) and call `output()`, `save()`, `download()`/`show()` (they return a response) or return the invoice itself.
Blade renders the template to HTML and dompdf turns it into a PDF. Requires PHP ^8.4, Laravel 12-13 (`illuminate/support`,
`view`, `filesystem`, `http`, `contracts`, `translation`; `ext-intl` and `illuminate/mail` are suggested), `nesbot/carbon` ^3.15, `dompdf/dompdf` ^3.1.6 and `ext-bcmath`. This is the 2.x line; 1.x is
history (see `UPGRADE.md`).

## Directory map

| Path | Role |
| --- | --- |
| `src/Invoice.php` | The main class. State is `public protected(set)` (templates read it, only fluent setters write it), money calculations, discounts/fees, `output()`/`save()`/`download()`/`show()` (responses), `toHtml()`, mail attachment. Implements `Responsable`, `Htmlable`, `Attachable`. Uses `Conditionable`, `Macroable`, `Tappable`. Not final on purpose (users extend it); `@phpstan-consistent-constructor` keeps `new static` safe. |
| `src/Item.php`, `src/TaxRate.php`, `src/Party.php`, `src/Discount.php`, `src/Fee.php` | Readonly value objects with `fromArray()` factories, so the array style of 1.x keeps working. |
| `src/Enums/` | `TaxType`, `Orientation`, `Direction`, `DocumentType`, `Stamp`, `Paper` (string backed; `DocumentType` and `Stamp` translate their labels at render time; `Paper` is a convenience, any dompdf paper name stays valid). |
| `src/Exceptions/` | One class per failure, each extends `InvalidArgumentException` and has a named constructor (`::for()`). |
| `src/Support/Money.php` | All decimal math (see "Money rules"). `src/Support/Translate.php` looks up `invoices::invoice.*` from PHP. `src/Support/Currencies.php` reads `resources/currencies.json` once per process. |
| `src/PdfRenderer.php` | Blade view to dompdf to bytes, with the invoice locale applied (restored afterwards). Bound in the container by the provider, configured from `invoices.pdf.*`. |
| `src/InvoiceFactory.php`, `src/Facades/Invoice.php` | Container-bound factory and its facade (`Invoice::make()` after `use ConsoleTVs\Invoices\Facades\Invoice;`; deliberately no auto-discovered global alias, apps often have their own `Invoice` model). |
| `src/Classes/Invoice.php` | Only a `class_alias` to `ConsoleTVs\Invoices\Invoice`, for 1.x imports. Deprecated, removed in 3.0. |
| `src/InvoicesServiceProvider.php` | Merges config, loads views (`invoices::` namespace), binds renderer and factory, loads translations (`lang/`, `invoices::invoice.*`), publish tags `invoices-config`, `invoices-views`, `invoices-translations`, `invoices`. |
| `config/invoices.php` | Defaults. Keys keep their 1.x meaning. |
| `resources/views/default.blade.php` | The default template. Published to `resources/views/vendor/invoices`. |
| `lang/<locale>/invoice.php` | Translations (en, es, ca, fr, de, it, pt, nl); every locale must have exactly the keys of `en` (a test checks it). |
| `tests/` | Pest + Orchestra Testbench. |

## How an invoice renders, end to end

1. `Invoice::make($name)` (or `InvoiceFactory::make()`, or the facade) builds an `Invoice` whose defaults come from
   `config('invoices.*')`. A bad currency or decimals value in the config throws right there.
2. Setters validate and store state. Amounts are never stored as results: `lineTotal()`, `subtotal()`, `tax()`,
   `taxTotal()` and `total()` derive them from the items on every call, so setter order never matters
   (`decimals()` after `addItem()` is fine).
3. `output()` asks `PdfRenderer::render()`: it builds `Dompdf\Options`, renders the view
   `invoices::<template>` with `['invoice' => $invoice]`, lays the HTML out, draws "N of M" on multi page documents when
   `withPagination` is on, and returns the `Dompdf` object. `output()` returns its bytes; `save()` writes them with the
   `Storage` facade; `download()`/`show()` wrap the bytes in an `Illuminate\Http\Response` (never stream directly).
   `toHtml()` renders only the view. Rendering runs inside `withLocale($invoice->locale)`; keep it that way so labels,
   dates and numbers follow the invoice.

## Money rules

- Amounts are plain decimal strings (`'-1234.50'`), never floats. Do not add `(float)`, `round()`, `number_format()` or
  `bcmath` calls outside `Support\Money`.
- User input goes through `Money::parse()` once, in the value object constructor. Floats are rendered with 14 decimals
  to hide binary noise (`0.1 + 0.2` is `0.3`); thousands separators (`'8,333.325'`) throw `InvalidNumber`.
- Products and percentages are computed exactly (scale = digits of the operands), then rounded once, half-up
  (away from zero), by `Money::round()`. The rounding points are: each line total, each tax. The subtotal, tax total and
  total are sums of rounded values, so the printed numbers always add up.
- Total order: subtotal, minus discounts (each on the subtotal), plus taxable fees = tax base, plus taxes (on the base),
  plus non-taxable fees = total. Discounts and fees are rounded individually; keep every printed line a rounded value.
- `Invoice::money()` uses `Number::currency()` only when the amount has at most 15 significant digits
  (`Money::fitsFloat()`); otherwise the exact formatter. Never cast a bigger amount to float.
- Formatting (`Money::format()`) works on the decimal string, so values beyond float precision print every digit.
- `decimals` is limited to `0..Money::MAX_DECIMALS`.

## Security invariants

- **Never enable `isPhpEnabled`.** It lets a template run PHP through `<script type="text/php">` (remote code
  execution). Page numbers are drawn from `PdfRenderer` instead.
- **Never disable TLS verification** (`httpContext`, `verify_peer`, ...) for remote resources.
- Keep `dompdf/dompdf` at ^3.1.6 or later; every older release has known CVEs.
- File access stays inside `pdf.chroot` (default `public_path()` and `storage_path('app')`). `resolveImageUrl()` never
  resolves a relative path outside `public_path()`.
- The only knobs are `pdf.remote_enabled`, `pdf.allowed_remote_hosts` and `pdf.chroot`. Do not add a switch for the
  two invariants above.

## Template and RTL

dompdf does not mirror tables or align text for `direction: rtl`, so the default template derives `$start`/`$end` and
reverses table columns itself. It also does not shape Arabic; the README says so. The font name is validated
(`InvalidFont`) because it is written into CSS. Default font is `Helvetica` (core font); `DejaVu Sans` for non-Latin.

## Conventions

- `declare(strict_types=1)` in every file, native types everywhere, `#[\Override]` on overrides.
- Fluent setters return `static`. State properties are `public protected(set)`; never make one publicly writable.
- A new failure gets its own exception class under `src/Exceptions/` with a named constructor.
- Document every symbol (Laravel-style docblocks, `[Name]` links, an `Example:` on public API).
- New user-facing text goes in `lang/*/invoice.php` for all eight locales, never hard-coded in the template.
- Breaking changes need an entry in `UPGRADE.md` and `CHANGELOG.md`.

## Commands

```bash
composer test      # Pest
composer analyse   # PHPStan level 9 (Larastan), no baseline
composer lint      # Pint, check only; `composer lint:fix` rewrites files
```

CI (`.github/workflows/tests.yml`) runs the tests (with `ext-intl`) on PHP 8.4, 8.5 and 8.6 with Laravel 12 and 13 (8.6 x 12 is excluded:
its dependencies do not resolve) plus a prefer-lowest leg, and PHPStan and Pint as separate jobs. `ci-passed` is the single required check.
The legacy StyleCI checks are dead webhooks; ignore them.
