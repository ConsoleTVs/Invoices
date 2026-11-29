<?php

declare(strict_types=1);

// Keeps the headline README example honest.

use Carbon\Carbon;
use ConsoleTVs\Invoices\Invoice;

it('computes the README example', function () {
    $invoice = Invoice::make()
        ->number(4021)
        ->addItem('Test Item', 10.25, 2, 1412)
        ->addItem('Test Item 2', 5, 2, 923, description: 'With a description')
        ->addItem('Test Item 3', 5, 2, 924, 'https://dummyimage.com/64x64/000/fff')
        ->taxRate('VAT', 21)
        ->withPagination()
        ->duplicateHeader()
        ->dueDate(Carbon::now()->addMonth());

    expect($invoice->total())->toBe('49.01');
});
