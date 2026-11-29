# Invoices

<p align="center">
<a href="https://github.com/ConsoleTVs/Invoices/actions/workflows/tests.yml"><img src="https://github.com/ConsoleTVs/Invoices/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
<a href="https://packagist.org/packages/consoletvs/invoices"><img src="https://poser.pugx.org/consoletvs/invoices/d/total.svg" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/consoletvs/invoices"><img src="https://poser.pugx.org/consoletvs/invoices/v/stable.svg" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/consoletvs/invoices"><img src="https://poser.pugx.org/consoletvs/invoices/license.svg" alt="License"></a>
</p>

## What is Invoices?

Invoices is a Laravel library that generates a PDF invoice for your customers. The PDF can be downloaded, streamed
in the browser or saved to a filesystem disk. It is highly customizable and you can modify the whole output view as well.

Requires PHP 8.4+, Laravel 12 or 13 and the `bcmath` extension. Coming from 1.x? Read [UPGRADE.md](UPGRADE.md).

```
composer require consoletvs/invoices
```

## Usage

```php
use Carbon\Carbon;
use ConsoleTVs\Invoices\Invoice;

$invoice = Invoice::make()
    ->number(4021)
    ->addItem('Test Item', 10.25, 2, 1412)
    ->addItem('Test Item 2', 5, 2, 923, description: 'With a description')
    ->addItem('Test Item 3', 5, 2, 924, 'https://dummyimage.com/64x64/000/fff')
    ->taxRate('VAT', 21)
    ->withPagination()
    ->duplicateHeader()
    ->dueDate(Carbon::now()->addMonth())
    ->notes('Lorem ipsum dolor sit amet, consectetur adipiscing elit.')
    ->customer([
        'name' => 'Jane Doe',
        'id' => '12345678A',
        'phone' => '+34 123 456 789',
        'address' => 'C / Unknown Street 1st',
        'zip' => '08241',
        'city' => 'Manresa',
        'country' => 'Spain',
    ]);

$invoice->total();                       // "49.01", amounts are decimal strings
$invoice->save('invoices/demo.pdf');     // stores it, see "Saving to a disk"
$bytes = $invoice->output();             // the raw PDF

return $invoice->download('demo');       // sends the PDF as a download
// or: return $invoice->show('demo');    // streams it inline in the browser
```

`Invoice::make()` is also available through the `ConsoleTVs\Invoices\Facades\Invoice` facade (`use ConsoleTVs\Invoices\Facades\Invoice;`, no global
alias is registered so it cannot clash with your own `Invoice` model) and the `InvoiceFactory` container binding. Items can be passed as `Item` objects or arrays
(`addItem(['name' => 'A', 'price' => 1, 'quantity' => 2])`, `addItems($rows)`), parties as `Party` objects or arrays,
and `->when($condition, fn ($invoice) => ...)` works as everywhere in Laravel.

`download()` and `show()` stream straight to the output, so they end the chain: call `save()` before them, not after.

Prices and quantities can be ints, floats or plain decimal strings (`'8333.325'`). Strings with thousands separators
(`'8,333.325'`) throw an `InvalidNumber` exception (an `InvalidArgumentException`). Nothing is calculated with floats:
every line total is rounded half-up to the invoice `decimals`, the subtotal is the sum of those line totals and every
tax is rounded on its own, so the numbers on the PDF always add up, even beyond float precision.

## Publishing config and views

```
php artisan vendor:publish --tag=invoices-config
php artisan vendor:publish --tag=invoices-views
```

This copies `config/invoices.php` and the templates to `resources/views/vendor/invoices` (`--tag=invoices` publishes both). Pick another template with
`->template('mytemplate')`.

## Saving to a disk

```php
$invoice->save('invoices/2026-001.pdf');        // default disk
$invoice->save('invoices/2026-001.pdf', 's3');  // named disk, returns the bool of Storage::put()
```

## Due date

The default due date is `+3 months` from the moment the invoice is created (`due_date` in the config accepts any
string Carbon can parse, a relative one such as `'+30 days'` is recommended). To remove it:

```php
$invoice->dueDate(null);      // for one invoice
// or 'due_date' => null in config/invoices.php for all of them
```

## Paper

```php
$invoice->paper(Paper::A4);
$invoice->paper('a4', Orientation::Landscape);
```

Defaults come from the `paper` (`letter`) and `orientation` (`portrait`) config keys.

## Tax rates

```php
$invoice->taxRates([
    TaxRate::percentage('VAT', 21),
    ['name' => 'Shipping', 'tax' => 5, 'tax_type' => 'fixed'],
]);

$invoice->taxRates([])->taxRate('VAT', 21);       // replace everything with one rate
$invoice->taxRate('Handling', 2.5, TaxType::Fixed); // add a rate to the existing ones
```

`taxRate()` appends to the rates already present (including the ones in `tax_rates` of the config). An invoice
without tax rates prints no tax row.

## Dates

Dates are printed with Carbon's `isoFormat` using the `date_format` config key (default `dddd D MMMM YYYY`).
`date()` and `dueDate()` accept any `DateTimeInterface`.

## Security

Invoices uses dompdf with PHP execution in templates disabled (never configurable), TLS verification enabled (never
configurable) and file access restricted.
Keep these in mind:

* **Remote fetching.** By default dompdf may download remote images (logo, item images). If you only use local files or
  data URIs, set `pdf.remote_enabled` to `false`; otherwise restrict it with `pdf.allowed_remote_hosts`
  (`['cdn.example.com']`). Never put untrusted URLs in the logo or item images.
* **Local files.** dompdf can only read files below `pdf.chroot`, which defaults to `public_path()` and
  `storage_path('app')`. Relative item images (`img/a.png`) are resolved to a file in `public_path()`.
* **Templates.** `<script type="text/php">` blocks are no longer executed. Page numbers ("1 of 3") are drawn by the
  package when `withPagination` is on and the invoice has more than one page.
* **dompdf.** Keep `dompdf/dompdf` at ^3.1.6 or later; older versions have known vulnerabilities.

Report vulnerabilities as described in [SECURITY.md](SECURITY.md).

## License

```
MIT License

Copyright (c) 2017 Erik Campobadal

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

```

## Special thanks

* [Codevio](https://github.com/codevio);
