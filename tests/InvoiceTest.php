<?php

// Covers money math, due dates, setters, currency lookup and input validation.

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use ConsoleTVs\Invoices\Classes\Invoice;

it('adds up the displayed line totals, taxes and total', function () {
    // 0.335 * 3 = 1.005 -> 1.01 (half-up) and 1.115 * 3 = 3.345 -> 3.35
    $invoice = Invoice::make()->taxRates([])
        ->addItem('A', 0.335, 3)
        ->addItem('B', '1.115', 3)
        ->taxRate('VAT', 21);

    expect($invoice->items[0]['totalPrice'])->toBe('1.01')
        ->and($invoice->items[1]['totalPrice'])->toBe('3.35')
        ->and($invoice->subTotalPriceFormatted())->toBe('4.36')
        // 4.36 * 21% = 0.9156 -> 0.92
        ->and($invoice->taxPriceFormatted(['tax' => 21, 'tax_type' => 'percentage']))->toBe('0.92')
        ->and($invoice->totalPriceFormatted())->toBe('5.28');
});

it('supports fixed taxes and several rates that sum to the total', function () {
    $invoice = Invoice::make()->taxRates([
        ['name' => 'VAT', 'tax' => 10, 'tax_type' => 'percentage'],
        ['name' => 'Fee', 'tax' => '2.505', 'tax_type' => 'fixed'],
    ])->addItem('A', 33.33, 1);

    expect($invoice->taxPriceFormatted(['tax' => 10, 'tax_type' => 'percentage']))->toBe('3.33')
        ->and($invoice->taxPriceFormatted(['tax' => '2.505', 'tax_type' => 'fixed']))->toBe('2.51')
        ->and($invoice->totalPriceFormatted())->toBe('39.17');
});

it('honors decimals, including when set after adding items', function () {
    $invoice = Invoice::make()->taxRates([])->addItem('A', 1.005, 1)->decimals(0);

    expect($invoice->items[0]['totalPrice'])->toBe('1')
        ->and($invoice->totalPriceFormatted())->toBe('1');

    $invoice->decimals(3);
    expect($invoice->items[0]['totalPrice'])->toBe('1.005');
});

it('rounds negative values away from zero and uses thousands separators', function () {
    $invoice = Invoice::make()->taxRates([])->addItem('Refund', -0.125, 1)->addItem('Big', 1234567.891, 2);

    expect($invoice->items[0]['totalPrice'])->toBe('-0.13')
        ->and($invoice->items[1]['totalPrice'])->toBe('2,469,135.78');
});

it('normalizes floats whose string form is scientific', function () {
    $invoice = Invoice::make()->decimals(8)->taxRates([])->addItem('Tiny', 1.0E-5, 3);

    expect($invoice->items[0]['price'])->toBe('0.00001')
        ->and($invoice->items[0]['totalPrice'])->toBe('0.00003000');
});

it('rejects non numeric prices and amounts', function () {
    Invoice::make()->addItem('Bad', '8,333.325');
})->throws(InvalidArgumentException::class, '8,333.325');

it('rejects non numeric amounts', function () {
    Invoice::make()->addItem('Bad', 1, 'two');
})->throws(InvalidArgumentException::class, 'amount');

it('stores amount and keeps the ammount alias', function () {
    $item = Invoice::make()->addItem('A', 2, 4)->items->first();

    expect($item->get('amount'))->toBe('4')->and($item->get('ammount'))->toBe('4');
});

it('throws a clear exception for unknown currencies', function () {
    Invoice::make()->currency('ZZZ')->formatCurrency();
})->throws(InvalidArgumentException::class, 'ZZZ');

it('returns the currency object', function () {
    expect(Invoice::make()->currency('USD')->formatCurrency()->symbol)->toBe('$');
});

it('resolves the relative default due date at creation time', function () {
    Carbon::setTestNow('2026-01-15 10:00:00');

    expect(Invoice::make()->due_date->toDateString())->toBe('2026-04-15');

    Carbon::setTestNow('2026-02-01 10:00:00');
    expect(Invoice::make()->due_date->toDateString())->toBe('2026-05-01');

    Carbon::setTestNow();
});

it('accepts absolute and null due dates from config', function () {
    config(['invoices.due_date' => '2030-05-06']);
    expect(Invoice::make()->due_date->toDateString())->toBe('2030-05-06');

    config(['invoices.due_date' => null]);
    expect(Invoice::make()->due_date)->toBeNull()
        ->and(Invoice::make()->due_date(Carbon::now())->due_date(null)->due_date)->toBeNull();
});

it('accepts any DateTimeInterface for date and due_date', function () {
    $invoice = Invoice::make()->date(new DateTime('2026-03-04'))->due_date(CarbonImmutable::parse('2026-04-05'));

    expect($invoice->date)->toBeInstanceOf(Carbon::class)
        ->and($invoice->date->toDateString())->toBe('2026-03-04')
        ->and($invoice->due_date->toDateString())->toBe('2026-04-05');
});

it('sets paper and orientation', function () {
    expect(Invoice::make()->paper)->toBe('letter');

    $invoice = Invoice::make()->paper('a4', 'landscape');
    expect($invoice->paper)->toBe('a4')->and($invoice->orientation)->toBe('landscape');
});

it('adds tax rates fluently with a snake case alias', function () {
    $invoice = Invoice::make()->tax_rates([])->taxRate('VAT', 21)->taxRate('Fee', 5, 'fixed');

    expect($invoice->tax_rates)->toBe([
        ['name' => 'VAT', 'tax' => 21, 'tax_type' => 'percentage'],
        ['name' => 'Fee', 'tax' => 5, 'tax_type' => 'fixed'],
    ]);
});

it('drops the config placeholder rate on taxRate but keeps real ones', function () {
    expect(Invoice::make()->taxRate('VAT', 21)->tax_rates)->toBe([
        ['name' => 'VAT', 'tax' => 21, 'tax_type' => 'percentage'],
    ]);

    config(['invoices.tax_rates' => [['name' => 'IVA', 'tax' => 4, 'tax_type' => 'percentage']]]);
    expect(Invoice::make()->taxRate('Fee', 1, 'fixed')->tax_rates)->toHaveCount(2);
});

it('rejects unknown tax types', function () {
    Invoice::make()->taxRate('X', 1, 'weird');
})->throws(InvalidArgumentException::class);

it('reports image and id columns as booleans', function () {
    $invoice = Invoice::make()->addItem('A', 1);

    expect($invoice->shouldDisplayImageColumn())->toBeFalse()
        ->and($invoice->shouldDisplayIdColumn())->toBeFalse();

    $invoice->addItem('B', 1, 1, 'SKU', 'https://example.com/a.png');
    expect($invoice->shouldDisplayImageColumn())->toBeTrue()
        ->and($invoice->shouldDisplayIdColumn())->toBeTrue();
});

it('resolves image urls without calling the app over HTTP', function () {
    $dir = public_path('img');
    @mkdir($dir);
    file_put_contents($dir.'/t.png', 'x');
    $invoice = Invoice::make();

    expect($invoice->resolveImageUrl('https://example.com/a.png'))->toBe('https://example.com/a.png')
        ->and($invoice->resolveImageUrl('data:image/png;base64,AAA'))->toBe('data:image/png;base64,AAA')
        ->and($invoice->resolveImageUrl('img/t.png'))->toBe(realpath($dir.'/t.png'))
        ->and($invoice->resolveImageUrl('/img/t.png?v=2'))->toBe(realpath($dir.'/t.png'))
        ->and($invoice->resolveImageUrl('../composer.json'))->toStartWith('http')
        ->and($invoice->resolveImageUrl(null))->toBeNull();

    unlink($dir.'/t.png');
    rmdir($dir);
});
