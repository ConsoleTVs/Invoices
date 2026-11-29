<?php

declare(strict_types=1);

use ConsoleTVs\Invoices\Invoice;
use ConsoleTVs\Invoices\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/** Render the default template of an invoice to HTML. */
function html(Invoice $invoice): string
{
    return view('invoices::default', ['invoice' => $invoice])->render();
}
