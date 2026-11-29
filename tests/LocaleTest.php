<?php

declare(strict_types=1);

// Covers translations, locale handling, money formatting, dates, fonts and right to left layout.

use Carbon\Carbon;
use ConsoleTVs\Invoices\Enums\Direction;
use ConsoleTVs\Invoices\Exceptions\InvalidDirection;
use ConsoleTVs\Invoices\Exceptions\InvalidFont;
use ConsoleTVs\Invoices\Invoice;
use ConsoleTVs\Invoices\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;

const SHIPPED_LOCALES = ['en', 'es', 'ca', 'fr', 'de', 'it', 'pt', 'nl'];

it('ships every key in every locale', function (string $locale) {
    $english = Arr::dot(require __DIR__.'/../lang/en/invoice.php');
    $translated = Arr::dot(require __DIR__."/../lang/$locale/invoice.php");

    expect(array_keys($translated))->toEqualCanonicalizing(array_keys($english))
        ->and(array_filter($translated, fn (string $text): bool => trim($text) === ''))->toBe([]);
})->with(SHIPPED_LOCALES);

it('renders translated labels per locale', function (string $locale) {
    $html = Invoice::make()->locale($locale)->number(1)->addItem('A', 1)->taxRate('VAT', 21)->customer(['id' => 'X1'])->toHtml();

    foreach (['date', 'due_date', 'number', 'business_details', 'customer_details', 'items', 'price', 'quantity', 'subtotal', 'totals', 'types.invoice'] as $key) {
        expect($html)->toContain(e(trans("invoices::invoice.$key", [], $locale)));
    }
})->with(SHIPPED_LOCALES);

it('renders Spanish labels, dates and amounts', function () {
    $html = Invoice::make()->locale('es')->number(7)->date(Carbon::parse('2026-03-04'))->dueDate(Carbon::parse('2026-04-05'))
        ->customer(['id' => 'X1'])->addItem('A', 12345.5)->toHtml();

    expect($html)->toContain('<html lang="es" dir="ltr">')
        ->toContain('Factura #7')->toContain('Fecha de vencimiento')->toContain('Datos del cliente')->toContain('Conceptos')
        ->toContain('miércoles 4 marzo 2026')->toContain('domingo 5 abril 2026')
        ->toContain('ID: X1')
        ->not->toContain('Due date')->not->toContain('Customer details');
});

it('falls back to English labels and plain amounts for a locale nobody knows', function () {
    expect(Invoice::make()->locale('xx')->addItem('A', 1234)->toHtml())->toContain('Customer details')->toContain('1,234.00 €');
});

it('uses the application locale when the invoice has none and follows its changes', function () {
    app()->setLocale('de');
    $invoice = Invoice::make()->addItem('A', 1);

    expect($invoice->resolvedLocale())->toBe('de')->and($invoice->toHtml())->toContain('Rechnung');

    app()->setLocale('fr');
    expect($invoice->toHtml())->toContain('Facture')->and($invoice->locale('es')->resolvedLocale())->toBe('es')
        ->and($invoice->locale(null)->resolvedLocale())->toBe('fr');
});

it('restores the application locale after rendering, also on failure', function () {
    app()->setLocale('en');
    $invoice = Invoice::make()->locale('es')->addItem('A', 1);

    $invoice->toHtml();
    expect(app()->getLocale())->toBe('en');

    $invoice->output();
    expect(app()->getLocale())->toBe('en');

    $invoice->pdfFilename();
    expect(app()->getLocale())->toBe('en');

    expect(fn () => $invoice->template('does-not-exist')->output())->toThrow(InvalidArgumentException::class)
        ->and(app()->getLocale())->toBe('en');
});

it('translates the page numbers', function () {
    expect(longInvoice(true)->locale('es')->output())->toStartWith('%PDF')
        ->and(trans('invoices::invoice.page_of', ['page' => 1, 'total' => 3], 'es'))->toBe('1 de 3')
        ->and(trans('invoices::invoice.page_of', ['page' => '{PAGE_NUM}', 'total' => '{PAGE_COUNT}'], 'en'))->toBe('{PAGE_NUM} of {PAGE_COUNT}');
});

it('formats money with Number::currency when intl is available', function () {
    expect(Invoice::make()->currency('USD')->locale('en')->money('12345.5'))->toBe('$12,345.50')
        ->and(Invoice::make()->locale('es')->money('12345.5'))->toContain('12.345,50')->toContain('€')
        ->and(Invoice::make()->locale('en')->decimals(0)->money('12345.5'))->toBe('€12,346')
        ->and(Invoice::make()->locale('en')->decimals(3)->money(1))->toBe('€1.000')
        ->and(Invoice::make()->locale('en')->money('-5'))->toBe('-€5.00')
        ->and(Invoice::make()->locale('en')->money('0'))->toBe('€0.00')
        ->and(Invoice::make()->locale('en')->money(0.1 + 0.2))->toBe('€0.30');
})->skip(!extension_loaded('intl'), 'ext-intl is not installed');

it('matches Number::currency exactly for amounts a float can hold', function () {
    foreach (['0.01', '999999999999.99', '123456789012.345', '-1.005'] as $amount) {
        $rounded = Money::round($amount, 2);

        expect(Invoice::make()->locale('de')->money($amount))->toBe(Number::currency((float) $rounded, 'EUR', 'de', 2));
    }
})->skip(!extension_loaded('intl'), 'ext-intl is not installed');

it('prints every digit of amounts beyond float precision', function () {
    expect(Invoice::make()->locale('es')->money('12345678901234567890.125'))->toBe('12,345,678,901,234,567,890.13 €')
        ->and(Invoice::make()->locale('es')->money('9007199254740993'))->toBe('9,007,199,254,740,993.00 €')   // 2^53 + 1, not a float
        ->and((new NoIntlInvoice)->money('12345678901234567890.125'))->toBe('12,345,678,901,234,567,890.13 €');
});

it('falls back to the symbol formatter without intl', function () {
    $invoice = (new NoIntlInvoice)->locale('es')->currency('USD');

    expect($invoice->money('12345.5'))->toBe('12,345.50 $')
        ->and($invoice->money(-1))->toBe('-1.00 $')
        ->and($invoice->decimals(0)->money('0.5'))->toBe('1 $')
        ->and($invoice->toHtml())->not->toBeEmpty();
});

it('formats dates with the config format in the invoice locale', function () {
    $date = Carbon::parse('2026-03-04');
    config(['invoices.date_format' => 'dddd D MMMM YYYY']);

    expect(Invoice::make()->formatDate($date))->toBe('Wednesday 4 March 2026')
        ->and(Invoice::make()->locale('fr')->formatDate($date))->toBe('mercredi 4 mars 2026')
        ->and(Invoice::make()->locale('de')->formatDate($date))->toBe('Mittwoch 4 März 2026');

    config(['invoices.date_format' => 'L']);
    expect(Invoice::make()->locale('en')->formatDate($date))->toBe('03/04/2026')
        ->and(Invoice::make()->locale('es')->formatDate($date))->toBe('04/03/2026');
});

it('uses Helvetica by default and lets you change the font', function () {
    $default = Invoice::make()->addItem('A', 1);

    expect($default->font)->toBe('Helvetica')
        ->and($default->toHtml())->toContain("font-family: 'Helvetica'")
        ->and($default->font('DejaVu Sans')->toHtml())->toContain("font-family: 'DejaVu Sans'");

    config(['invoices.font' => 'Times']);
    expect(Invoice::make()->font)->toBe('Times');
});

it('rejects font names that could break out of the CSS', function (string $font) {
    Invoice::make()->font($font);
})->with(["x';} body {display:none", 'a;b', '', "x\nb", '<b>'])->throws(InvalidFont::class);

it('embeds far less with Helvetica than with DejaVu Sans', function () {
    $helvetica = Invoice::make()->addItem('Café', 1)->font('Helvetica')->output();
    $dejavu = Invoice::make()->addItem('Café', 1)->font('DejaVu Sans')->output();

    expect($helvetica)->toContain('/BaseFont /Helvetica')->not->toContain('DejaVuSans')
        ->and($dejavu)->toContain('DejaVuSans')
        ->and(strlen($dejavu))->toBeGreaterThan(strlen($helvetica) * 2);
});

it('renders Latin accents and the euro sign with Helvetica', function () {
    $pdf = Invoice::make()->locale('ca')->customer(['name' => 'Núria Pérez l·l'])->addItem('Ñandú €', 1)->output();

    expect($pdf)->toStartWith('%PDF');
});

it('is left to right by default and right to left for Arabic, Persian, Hebrew and Urdu', function (string $locale, Direction $direction) {
    expect(Invoice::make()->locale($locale)->resolvedDirection())->toBe($direction);
})->with([
    ['en', Direction::Ltr], ['es', Direction::Ltr], ['ar', Direction::Rtl], ['ar_SA', Direction::Rtl],
    ['fa', Direction::Rtl], ['he-IL', Direction::Rtl], ['ur', Direction::Rtl],
]);

it('mirrors the layout for right to left locales', function () {
    $ltr = Invoice::make()->addItem('A', 1, 1, 'id1')->toHtml();
    $rtl = Invoice::make()->locale('ar')->addItem('A', 1, 1, 'id1')->toHtml();

    expect($rtl)->toContain('dir="rtl"')->toContain('lang="ar"')
        ->toContain('right: 0pt')->toContain('margin-right: 300pt')->toContain('text-align: right')
        ->and($ltr)->toContain('dir="ltr"')->toContain('margin-left: 300pt')->toContain('text-align: left')
        // Columns and totals cells are reversed: the line total comes first, the "#" column last.
        ->and(strpos($rtl, '<th>Total</th>'))->toBeLessThan((int) strpos($rtl, '<th>#</th>'))
        ->and(strpos($ltr, '<th>#</th>'))->toBeLessThan((int) strpos($ltr, '<th>Total</th>'));
});

it('can force the direction either way and validates it', function () {
    expect(Invoice::make()->direction('rtl')->toHtml())->toContain('dir="rtl"')
        ->and(Invoice::make()->direction(Direction::Rtl)->direction)->toBe(Direction::Rtl)
        ->and(Invoice::make()->locale('ar')->direction('ltr')->toHtml())->toContain('dir="ltr"')
        ->and(Invoice::make()->locale('ar')->direction('rtl')->direction(null)->resolvedDirection())->toBe(Direction::Rtl)
        ->and(fn () => Invoice::make()->direction('up'))->toThrow(InvalidDirection::class, 'up');
});

it('renders a real right to left PDF', function () {
    $pdf = Invoice::make()->locale('ar')->font('DejaVu Sans')->customer(['name' => 'مرحبا'])->addItem('A', 1)->output();

    expect($pdf)->toStartWith('%PDF');
});
