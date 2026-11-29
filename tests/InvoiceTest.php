<?php

declare(strict_types=1);

// Covers money totals, setters, due dates, currency lookup, input validation and traits.

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use ConsoleTVs\Invoices\Enums\Orientation;
use ConsoleTVs\Invoices\Enums\Paper;
use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\InvalidDecimals;
use ConsoleTVs\Invoices\Exceptions\InvalidNumber;
use ConsoleTVs\Invoices\Exceptions\InvalidOrientation;
use ConsoleTVs\Invoices\Exceptions\UnknownCurrency;
use ConsoleTVs\Invoices\Exceptions\UnknownTaxType;
use ConsoleTVs\Invoices\Invoice;
use ConsoleTVs\Invoices\Item;
use ConsoleTVs\Invoices\Party;
use ConsoleTVs\Invoices\TaxRate;

it('adds up the displayed line totals, taxes and total', function () {
    // 0.335 * 3 = 1.005 -> 1.01 (half-up) and 1.115 * 3 = 3.345 -> 3.35
    $invoice = Invoice::make()
        ->addItem('A', 0.335, 3)
        ->addItem('B', '1.115', 3)
        ->taxRate('VAT', 21);

    expect($invoice->lineTotal($invoice->items[0]))->toBe('1.01')
        ->and($invoice->lineTotal($invoice->items[1]))->toBe('3.35')
        ->and($invoice->subtotal())->toBe('4.36')
        // 4.36 * 21% = 0.9156 -> 0.92
        ->and($invoice->tax($invoice->taxRates[0]))->toBe('0.92')
        ->and($invoice->taxTotal())->toBe('0.92')
        ->and($invoice->total())->toBe('5.28')
        ->and($invoice->formattedTotal())->toBe('5.28');
});

it('supports fixed taxes and several rates that sum to the total', function () {
    $invoice = Invoice::make()->taxRates([
        ['name' => 'VAT', 'tax' => 10, 'tax_type' => 'percentage'],
        TaxRate::fixed('Fee', '2.505'),
    ])->addItem('A', 33.33);

    expect($invoice->tax($invoice->taxRates[0]))->toBe('3.33')
        ->and($invoice->tax($invoice->taxRates[1]))->toBe('2.51')
        ->and($invoice->formattedTaxTotal())->toBe('5.84')
        ->and($invoice->total())->toBe('39.17');
});

it('has zero totals without items', function () {
    $invoice = Invoice::make()->taxRate('VAT', 21);

    expect($invoice->subtotal())->toBe('0.00')
        ->and($invoice->taxTotal())->toBe('0.00')
        ->and($invoice->formattedTotal())->toBe('0.00');
});

it('honors decimals, including when set after adding items', function () {
    $invoice = Invoice::make()->addItem('A', 1.005)->decimals(0);

    expect($invoice->lineTotal($invoice->items[0]))->toBe('1')
        ->and($invoice->total())->toBe('1');

    $invoice->decimals(3);
    expect($invoice->lineTotal($invoice->items[0]))->toBe('1.005');
});

it('rejects decimals out of range', function (int $decimals) {
    Invoice::make()->decimals($decimals);
})->with([-1, 21])->throws(InvalidDecimals::class);

it('handles negative values and thousands separators', function () {
    $invoice = Invoice::make()->addItem('Refund', -0.125)->addItem('Big', 1234567.891, 2);

    expect($invoice->lineTotal($invoice->items[0]))->toBe('-0.13')
        ->and($invoice->format($invoice->lineTotal($invoice->items[1])))->toBe('2,469,135.78')
        ->and($invoice->format('-1234.5'))->toBe('-1,234.50');
});

it('is exact beyond float precision', function () {
    $invoice = Invoice::make()->addItem('Huge', '12345678901234567890.12', 3)->addItem('Cent', '0.01');

    expect($invoice->subtotal())->toBe('37037036703703703670.37')
        ->and($invoice->formattedTotal())->toBe('37,037,036,703,703,703,670.37');
});

it('handles many decimals', function () {
    $invoice = Invoice::make()->decimals(8)->addItem('Tiny', 1.0E-5, 3)->addItem('Sat', '0.123456789');

    expect($invoice->items[0]->price)->toBe('0.00001')
        ->and($invoice->lineTotal($invoice->items[0]))->toBe('0.00003000')
        ->and($invoice->lineTotal($invoice->items[1]))->toBe('0.12345679')
        ->and($invoice->taxRate(TaxRate::percentage('x', '0.000001'))->tax($invoice->taxRates[0]))->toBe('0.00000000');
});

it('rejects non numeric prices and quantities', function () {
    expect(fn () => Invoice::make()->addItem('Bad', '8,333.325'))->toThrow(InvalidNumber::class, '8,333.325')
        ->and(fn () => Invoice::make()->addItem('Bad', 1, 'two'))->toThrow(InvalidNumber::class, 'quantity')
        ->and(fn () => Invoice::make()->addItem('Bad'))->toThrow(InvalidNumber::class, 'price');
});

it('adds items as an Item, an array, several values or many at once', function () {
    $invoice = Invoice::make()
        ->addItem(new Item('A', 1))
        ->addItem(['name' => 'B', 'price' => '2.50', 'quantity' => 2, 'id' => 7])
        ->addItem('C', 3, 1, 'SKU', 'img.png', 'About C')
        ->addItems([['name' => 'D', 'price' => 4], new Item('E', 5)]);

    expect($invoice->items)->toHaveCount(5)
        ->and($invoice->items[1]->id)->toBe('7')
        ->and($invoice->items[2]->description)->toBe('About C')
        ->and($invoice->subtotal())->toBe('18.00');

    $invoice->popItem();
    expect($invoice->items)->toHaveCount(4)->and($invoice->subtotal())->toBe('13.00');
    expect(Invoice::make()->popItem()->items)->toBe([]);
});

it('throws a clear exception for unknown currencies and normalises the case', function () {
    expect(fn () => Invoice::make()->currency('ZZZ'))->toThrow(UnknownCurrency::class, 'ZZZ');

    $invoice = Invoice::make()->currency('usd');
    expect($invoice->currency)->toBe('USD')->and($invoice->currencySymbol)->toBe('$');
});

it('rejects an unknown currency from the config', function () {
    config(['invoices.currency' => 'ZZZ']);

    Invoice::make();
})->throws(UnknownCurrency::class);

it('resolves the relative default due date at creation time', function () {
    Carbon::setTestNow('2026-01-15 10:00:00');

    expect(Invoice::make()->dueDate?->toDateString())->toBe('2026-04-15');

    Carbon::setTestNow('2026-02-01 10:00:00');
    expect(Invoice::make()->dueDate?->toDateString())->toBe('2026-05-01');

    Carbon::setTestNow();
});

it('accepts absolute and null due dates from config', function () {
    config(['invoices.due_date' => '2030-05-06']);
    expect(Invoice::make()->dueDate?->toDateString())->toBe('2030-05-06');

    config(['invoices.due_date' => null]);
    expect(Invoice::make()->dueDate)->toBeNull()
        ->and(Invoice::make()->dueDate(Carbon::now())->dueDate(null)->dueDate)->toBeNull();
});

it('accepts any DateTimeInterface for date and dueDate', function () {
    $invoice = Invoice::make()->date(new DateTime('2026-03-04'))->dueDate(CarbonImmutable::parse('2026-04-05'));

    expect($invoice->date)->toBeInstanceOf(CarbonImmutable::class)
        ->and($invoice->date->toDateString())->toBe('2026-03-04')
        ->and($invoice->dueDate?->toDateString())->toBe('2026-04-05');
});

it('sets paper and orientation from strings, enums and custom sizes', function () {
    $invoice = Invoice::make();
    expect($invoice->paper)->toBe('letter')->and($invoice->orientation)->toBe(Orientation::Portrait);

    $invoice->paper('A4', 'landscape');
    expect($invoice->paper)->toBe('a4')->and($invoice->orientation)->toBe(Orientation::Landscape);

    $invoice->paper(Paper::Legal, Orientation::Portrait);
    expect($invoice->paper)->toBe('legal');

    $invoice->paper([0, 0, '300', 400]);
    expect($invoice->paper)->toBe([0.0, 0.0, 300.0, 400.0]);

    expect(fn () => $invoice->paper('a4', 'diagonal'))->toThrow(InvalidOrientation::class);
});

it('reads paper and orientation from the config', function () {
    config(['invoices.paper' => 'a5', 'invoices.orientation' => 'landscape']);

    $invoice = Invoice::make();
    expect($invoice->paper)->toBe('a5')->and($invoice->orientation)->toBe(Orientation::Landscape);
});

it('adds tax rates fluently', function () {
    $invoice = Invoice::make()->taxRates([])->taxRate('VAT', 21)->taxRate('Fee', 5, 'fixed')->taxRate(TaxRate::fixed('Tip', 1));

    expect($invoice->taxRates)->toHaveCount(3)
        ->and($invoice->taxRates[0]->type)->toBe(TaxType::Percentage)
        ->and($invoice->taxRates[1]->type)->toBe(TaxType::Fixed)
        ->and($invoice->taxRates[1]->rate)->toBe('5');
});

it('starts without taxes and ignores the 1.x placeholder rate in the config', function () {
    expect(Invoice::make()->taxRates)->toBe([]);

    config(['invoices.tax_rates' => [
        ['name' => '', 'tax' => 0, 'tax_type' => 'percentage'],
        ['name' => 'IVA', 'tax' => 4, 'tax_type' => 'percentage'],
    ]]);

    expect(Invoice::make()->taxRates)->toHaveCount(1)
        ->and(Invoice::make()->taxRate('Fee', 1, 'fixed')->taxRates)->toHaveCount(2);
});

it('rejects unknown tax types', function () {
    Invoice::make()->taxRate('X', 1, 'weird');
})->throws(UnknownTaxType::class);

it('sets parties from arrays and objects', function () {
    $invoice = Invoice::make()->customer(['name' => 'Jane'])->business(new Party(name: 'Acme'));

    expect($invoice->customer->name)->toBe('Jane')
        ->and($invoice->business->name)->toBe('Acme')
        ->and(Invoice::make()->business->name)->toBe(config('invoices.business_details.name'));
});

it('sets simple state through fluent setters', function () {
    $invoice = Invoice::make()
        ->name('Credit note')->number(12)->notes('n')->footnote('f')->template('other')
        ->logo('a.png', 90)->withPagination(false)->duplicateHeader();

    expect($invoice->name)->toBe('Credit note')
        ->and($invoice->number)->toBe(12)
        ->and($invoice->notes)->toBe('n')
        ->and($invoice->footnote)->toBe('f')
        ->and($invoice->template)->toBe('other')
        ->and($invoice->logo)->toBe('a.png')
        ->and($invoice->logoHeight)->toBe(90)
        ->and($invoice->withPagination)->toBeFalse()
        ->and($invoice->duplicateHeader)->toBeTrue()
        ->and($invoice->logo(null)->logo)->toBeNull()
        ->and($invoice->logoHeight)->toBe(90);
});

it('does not allow assigning state from outside', function () {
    $invoice = Invoice::make();

    expect(fn () => $invoice->name = 'x')->toThrow(Error::class);
});

it('supports conditionable, tappable and macros', function () {
    $invoice = Invoice::make()
        ->when(true, fn (Invoice $invoice) => $invoice->notes('yes'))
        ->when(false, fn (Invoice $invoice) => $invoice->notes('no'))
        ->tap(fn (Invoice $invoice) => $invoice->footnote('tapped'));

    expect($invoice->notes)->toBe('yes')->and($invoice->footnote)->toBe('tapped');

    Invoice::macro('shout', fn () => $this->notes('LOUD'));
    expect(Invoice::make()->shout()->notes)->toBe('LOUD');
});

it('can be extended', function () {
    $child = new class extends Invoice
    {
        public function renamed(): static
        {
            $this->name = 'Child';

            return $this;
        }
    };

    expect($child::make()->heading())->toBe('Invoice')
        ->and($child->renamed()->name)->toBe('Child');
});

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
