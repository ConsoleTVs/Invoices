<?php

declare(strict_types=1);

// Keeps the code examples of the README honest.

use Carbon\Carbon;
use ConsoleTVs\Invoices\Discount;
use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Invoice;

it('computes the README quick start', function () {
    $invoice = Invoice::make()
        ->number(4021)
        ->addItem('Test Item', 10.25, 2, 1412)
        ->addItem('Test Item 2', 5, 2, 923, description: 'With a description')
        ->addItem('Test Item 3', 5, 2, 924, 'https://dummyimage.com/64x64/000/fff')
        ->taxRate('VAT', 21)
        ->dueDate(Carbon::now()->addMonth());

    expect($invoice->total())->toBe('49.01')
        ->and($invoice->pdfFilename())->toBe('invoice-4021.pdf');
});

it('computes the README calculation example', function () {
    $invoice = Invoice::make()
        ->addItem('Item', '33.33')
        ->discount('Early payment', 10)
        ->fee('Delivery', '1.005')
        ->fee('Deposit', 2.5, taxable: false)
        ->taxRate('VAT', 21);

    expect($invoice->subtotal())->toBe('33.33')
        ->and($invoice->discountTotal())->toBe('3.33')
        ->and($invoice->feeTotal())->toBe('3.51')
        ->and($invoice->taxBase())->toBe('31.01')
        ->and($invoice->taxTotal())->toBe('6.51')
        ->and($invoice->total())->toBe('40.02');
});

it('accepts every discount form of the README', function () {
    $invoice = Invoice::make()->addItem('A', 100)
        ->discount('Early payment', 10)
        ->discount('Voucher', 5, TaxType::Fixed)
        ->discount(Discount::percentage('Loyalty', 2.5));

    expect($invoice->discountTotal())->toBe('17.50');
});

it('attaches and downloads as the README shows', function () {
    $invoice = Invoice::make()->number(4021)->addItem('A', 1)->filename('invoice-2026-001');

    expect($invoice->download()->headers->get('Content-Disposition'))->toBe('attachment; filename=invoice-2026-001.pdf')
        ->and($invoice->download('Q3 report')->headers->get('Content-Disposition'))->toBe('attachment; filename="Q3 report.pdf"')
        ->and(Invoice::make()->locale('es')->number(4021)->pdfFilename())->toBe('factura-4021.pdf');
});
