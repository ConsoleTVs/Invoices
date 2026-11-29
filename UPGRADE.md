# Upgrading from 1.x to 2.0

This guide lists every breaking change between 1.9 and 2.0, with the change you need to make. Read "Requirements" and
the checklist first.

## Requirements

| | 1.x | 2.0 |
| --- | --- | --- |
| PHP | 8.1 or newer | **8.4 or newer** (tested on 8.4, 8.5 and 8.6) |
| Laravel (`illuminate/support`, `view`, `filesystem`) | 10, 11, 12 or 13 | **12 or 13** |
| `nesbot/carbon` | 2.72 or 3 | **3.15 or newer** |
| `dompdf/dompdf` | ^3.1.6 | ^3.1.6 |

Applications on older PHP or Laravel versions stay on `^1.9`, which keeps working there.

```bash
composer require consoletvs/invoices:^2.0
```

## Quick checklist

1. Update the requirements above.
2. Change `use ConsoleTVs\Invoices\Classes\Invoice;` to `use ConsoleTVs\Invoices\Invoice;` (the old name still works as a
   deprecated alias, but it is removed in 3.0).
3. Rename the snake_case methods (table below) and `amount` to `quantity`.
4. Replace `PDF::generate()` and any use of `Classes\PDF` with `Invoice::output()` or the `PdfRenderer` class.
5. Re-publish or port your custom templates (see "Templates"); a published 1.x template does not work with 2.0.
6. Re-publish the config if you want the cleaned version (`php artisan vendor:publish --tag=invoices-config --force`);
   old configs keep working.

## Namespace and files

| 1.x | 2.0 |
| --- | --- |
| `ConsoleTVs\Invoices\Classes\Invoice` | `ConsoleTVs\Invoices\Invoice` (the old name is a deprecated `class_alias`, only the class name is kept: the methods below are renamed) |
| `ConsoleTVs\Invoices\Classes\PDF` (static `PDF::generate()`) | `ConsoleTVs\Invoices\PdfRenderer`, resolved from the container |
| `ConsoleTVs\Invoices\Traits\Setters` | removed; the setters live on `Invoice` |
| `Config/invoices.php`, `Templates/`, `Currencies.json` | `config/invoices.php`, `resources/views/`, `resources/currencies.json` (only matters if you referenced the files by path) |

```php
// Before
use ConsoleTVs\Invoices\Classes\Invoice;
use ConsoleTVs\Invoices\Classes\PDF;

$bytes = PDF::generate($invoice, 'default')->output();

// After
use ConsoleTVs\Invoices\Invoice;

$bytes = $invoice->output();
```

## Renamed methods

Every snake_case method is gone, with no alias.

| 1.x | 2.0 |
| --- | --- |
| `due_date($date)` | `dueDate($date)`; the argument is required, pass `null` to remove the due date |
| `with_pagination($bool)` | `withPagination($bool = true)` |
| `duplicate_header($bool)` | `duplicateHeader($bool = true)` |
| `tax_rates($rates)` | `taxRates($rates)` |
| `logo($url)` | `logo($url, $height = null)`; `null` removes the logo |
| `formatMoney($value)` | `format($amount)` |
| `subTotalPriceFormatted()` | `formattedSubtotal()` |
| `totalPriceFormatted()` | `formattedTotal()` |
| `taxPriceFormatted($rate)` | `format($invoice->tax($taxRate))` |
| `formatCurrency()->symbol` | `$invoice->currencySymbol` |
| `detailLines($details)` | `$invoice->business->lines()` / `$invoice->customer->lines()` |
| `isPlaceholderTaxRate($rate)` | removed (see "Tax rates") |
| private `subTotalPrice()`, `totalPrice()`, `taxPrice()` | public `subtotal()`, `total()`, `tax($taxRate)`, plus `taxTotal()` and `lineTotal($item)` |

`name()`, `template()`, `number()`, `date()`, `notes()`, `footnote()`, `currency()`, `decimals()`, `business()`,
`customer()`, `paper()`, `taxRates()`, `taxRate()`, `addItem()`, `popItem()`, `save()`, `download()`, `show()` keep
their names.

## Items: `quantity` replaces `amount`

The item field is called `quantity` (the 1.x name `amount`, and its `ammount` typo alias, are gone), and the default id
is `null` instead of `'-'`.

```php
// Before
$invoice->addItem('Widget', 10.25, 2, '-', 'img/widget.png');
$item['amount']; $item['ammount']; $item['totalPrice']; $item['id'];

// After
$invoice->addItem('Widget', 10.25, 2, null, 'img/widget.png');
$invoice->addItem(new Item('Widget', 10.25, quantity: 2, imageUrl: 'img/widget.png'));
$invoice->addItem(['name' => 'Widget', 'price' => 10.25, 'quantity' => 2]);
$invoice->addItems($rows); // any iterable of Item objects or arrays

$item->quantity; $item->id; $invoice->lineTotal($item);
```

The positional arguments of `addItem()` are the same as in 1.x, with an optional `$description` added at the end.
`$invoice->items` is a plain array of `Item` objects, not a `Collection` of collections; the line total is no longer
stored on the item, call `lineTotal($item)`.

## Properties are read only

State is readable from the outside and templates (`$invoice->name`, `->items`, `->dueDate`...) but can only be changed
through the fluent setters. Assigning (`$invoice->footnote = '...'`) now throws an `Error`.

| 1.x property | 2.0 property |
| --- | --- |
| `business_details` (`Collection`) | `business` (`Party`) |
| `customer_details` (`Collection`) | `customer` (`Party`) |
| `tax_rates` (array of arrays) | `taxRates` (list of `TaxRate`) |
| `due_date`, `with_pagination`, `duplicate_header`, `logo_height` | `dueDate`, `withPagination`, `duplicateHeader`, `logoHeight` |
| `date`, `due_date` (`Carbon`) | `date`, `dueDate` (`CarbonImmutable`) |
| `orientation` (string) | `orientation` (`Orientation` enum, `->value` is the string) |

`business()` and `customer()` accept the old arrays or a `Party`. The old `location` key still works and is the
`address` of the party; `email` and `extra` (a list of free form lines) are new.

## Money

Amounts are now decimal strings end to end, with no float conversion anywhere, so values beyond float precision are
exact. The public methods `lineTotal()`, `subtotal()`, `tax()`, `taxTotal()` and `total()` return numeric strings
with exactly `decimals` digits; `format()` and `formatted*()` add the thousands separator.

Rounding is unchanged (half-up, each line and each tax rounded on its own). Formatting no longer goes through
`number_format((float) ...)`, so large amounts do not lose digits. `decimals()` must be between 0 and 20 and throws
`InvalidDecimals` otherwise.

## Tax rates

- The config default is now `'tax_rates' => []`. A published 1.x config with the blank placeholder rate keeps working:
  a rate with an empty name and a zero tax is ignored.
- `taxRate()` no longer removes anything; it appends. It also accepts a `TaxRate`:
  `$invoice->taxRate(TaxRate::percentage('VAT', 21))`.
- `taxRates()` accepts a list of arrays (`name`, `tax` or `rate`, `tax_type` or `type`) or `TaxRate` objects; the type
  can be the `TaxType` enum or the strings `percentage` and `fixed`. An unknown type throws `UnknownTaxType`.

## Rendering: `PdfRenderer` replaces `PDF`

`PDF::generate($invoice, $template)` is gone. Use `$invoice->output()` for the bytes, or resolve the renderer when you
need the dompdf object:

```php
$dompdf = app(PdfRenderer::class)->render($invoice);
```

The security settings are the ones of 1.9: PHP execution is off and TLS is verified, neither configurable.
`save($path, $disk = null)` is unchanged. `download()` and `show()` changed, see "Responses". 1.x
lower-cased the template name; 2.0 uses it exactly as given, so `->template('Custom')` needs a `Custom` view.

## Responses: `download()` and `show()` return a response

In 1.x, `download($name)` and `show($name)` streamed straight to the output and returned nothing, so nothing could
follow them. In 2.0 they build and return an `Illuminate\Http\Response` (with `Content-Type`, `Content-Length` and
`Content-Disposition`), which you must return from your controller. Direct streaming is gone.

```php
// Before: wrote the PDF to the output and ended the request
$invoice->download('demo');

// After
return $invoice->download('demo');   // attachment
return $invoice->show('demo');       // inline, also ->stream()
return $invoice;                     // inline, the invoice is Responsable
```

- The name is now optional (`?string`) and `.pdf` is appended when missing (1.x passed it to dompdf as is, which
  added it too). Without a name the file is called after the heading and number (`invoice-4021.pdf`); set one for all
  outputs with `->filename('name')`.
- Code that called `ob_start()` around them, or relied on them returning `void`, must be changed.

## Translations, locale and the default template

- The default template is fully translated (`invoices::invoice.*`, English, Spanish, Catalan, French, German, Italian,
  Portuguese and Dutch ship with the package). Publish them with `--tag=invoices-translations`. Texts that you
  changed in a published template stay as you wrote them; re-publish and port your changes to get translations.
- `->locale('es')` sets the locale of labels, dates and numbers while rendering; the default is the application
  locale. Dates are now printed in that locale, so an application in Spanish prints `miercoles` where 1.x printed
  English day names.
- `Party::lines()` no longer hard-codes `ID: `; it takes the label (`lines(__('invoices::invoice.id'))`) and prints the
  bare id without one. Custom templates that call `lines()` must pass the label.
- Amounts are printed by `$invoice->money($amount)`: with `ext-intl`, in the locale's currency format
  (`1.234,50 €` for Spanish) instead of `1,234.50 €`; without it, as before. Custom templates keep working with
  `format()` and `currencySymbol`; switch to `money()` to get the new formatting.
- `Invoice::$name` is now `?string`, null by default, and the heading is the translated name of the document type.
  Use `$invoice->heading()` in templates. `make('Invoice')` still prints exactly `Invoice`; omit the argument to
  translate.
- Percentage taxes are calculated on the tax base (subtotal minus discounts plus taxable fees); without discounts and
  fees that is the subtotal, as before.

## Font: Helvetica replaces DejaVu Sans

The default template now uses `Helvetica` (a PDF core font, nothing embedded: PDFs are about a third of the size,
issue #53). It covers Latin alphabets only. **If you print Cyrillic, Greek, Arabic, Hebrew, CJK or other non-Latin
text, set the font back**:

```php
'font' => 'DejaVu Sans',          // config/invoices.php
$invoice->font('DejaVu Sans');    // or per invoice
```

The page numbers ("1 of 3") use the invoice font too.

## Dependencies

`illuminate/contracts`, `illuminate/http` and `illuminate/translation` are now required (they are part of every Laravel
application). `ext-intl` and `illuminate/mail` are suggested: the first for currency formatting, the second to attach an
invoice to an email.

## Templates

Published 1.x templates read removed properties and methods, so they have to be ported. Re-publishing and re-applying
your changes is the easiest way:

```bash
php artisan vendor:publish --tag=invoices-views --force
```

| 1.x template code | 2.0 |
| --- | --- |
| `$invoice->due_date`, `->duplicate_header`, `->logo_height` | `->dueDate`, `->duplicateHeader`, `->logoHeight` |
| `$invoice->detailLines($invoice->business_details)` | `$invoice->business->lines()` |
| `$invoice->business_details->count() == 0` | `$invoice->business->isEmpty()` |
| `$item->get('name')`, `get('amount')`, `get('totalPrice')` | `$item->name`, `$item->quantity`, `$invoice->format($invoice->lineTotal($item))` |
| `$invoice->formatMoney($item->get('price'))` | `$invoice->format($item->price)` |
| `$invoice->formatCurrency()->symbol` | `$invoice->currencySymbol` |
| `$invoice->subTotalPriceFormatted()` | `$invoice->formattedSubtotal()` |
| `@foreach($invoice->tax_rates as $rate)` with `$rate['name']` | `@foreach($invoice->taxRates as $rate)` with `$rate->name`, `$rate->rate`, `$rate->type` |
| `$invoice->taxPriceFormatted((object) $rate)` | `$invoice->format($invoice->tax($rate))` |
| `$invoice->name` | `$invoice->heading()` |
| `$invoice->formatMoney($x).' '.$symbol` | `$invoice->money($x)` |
| hard-coded English labels | `__('invoices::invoice.<key>')` |

## Config

- Keys and their meaning are unchanged. `business_details.location` is now called `address` (the old key is accepted).
- `tax_rates` defaults to an empty list (see "Tax rates").
- New `font` key (default `Helvetica`), see "Font". Old configs get the default.
- The `paper` key may also be a `[0, 0, width, height]` array.
- An unknown `currency`, out of range `decimals` or invalid `orientation` in the config throws as soon as an invoice is
  created, not when it is rendered.

## Validation and exceptions

Errors are specific classes under `ConsoleTVs\Invoices\Exceptions`, all extending `InvalidArgumentException`, so
existing `catch (InvalidArgumentException)` blocks keep working: `InvalidNumber`, `InvalidDecimals`,
`InvalidOrientation`, `InvalidItem`, `UnknownCurrency`, `UnknownTaxType`, `InvalidDirection`, `InvalidFont` and
`InvalidAdjustment`. Currency codes are validated by
`currency()` (case insensitive, stored upper case) instead of when the PDF is rendered.

## New in 2.0

- `Invoice::make()` also through the `ConsoleTVs\Invoices\Facades\Invoice` facade (import it with `use`; no global alias is registered, to avoid clashing with an app's own `Invoice` model) and the `InvoiceFactory` container binding.
- `output()`: the raw PDF bytes.
- `Invoice` is `Macroable`, `Conditionable` (`->when()`) and `Tappable`.
- Publish tags `invoices-config`, `invoices-views` and `invoices-translations`; `invoices` still publishes all.
- Laravel integration: `Responsable`, `Htmlable` (`toHtml()`) and `Attachable` (`->attach($invoice)`), `filename()`.
- `locale()`, `direction()` (right to left), `font()`, `stamp()` / `paid()` / `void()`.
- `discount()`, `fee()`, `taxBase()`, `discountTotal()`, `feeTotal()`; `Invoice::quote()`, `receipt()`,
  `creditNote()`, `proforma()` and `type()`.
- `Item`, `TaxRate` and `Party` value objects; `TaxType`, `Orientation` and `Paper` enums.
