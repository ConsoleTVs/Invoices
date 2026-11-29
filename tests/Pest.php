<?php

declare(strict_types=1);

use ConsoleTVs\Invoices\Invoice;
use ConsoleTVs\Invoices\PdfRenderer;
use ConsoleTVs\Invoices\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/** Render the default template of an invoice to HTML. */
function html(Invoice $invoice): string
{
    return view('invoices::default', ['invoice' => $invoice])->render();
}

/** An invoice that behaves as if ext-intl were not installed, to exercise the plain money formatter. */
class NoIntlInvoice extends Invoice
{
    #[\Override]
    protected function hasIntl(): bool
    {
        return false;
    }
}

/** Render an invoice to a laid out dompdf document through the container's renderer. */
function pdf(Invoice $invoice): Dompdf\Dompdf
{
    return app(PdfRenderer::class)->render($invoice);
}

/** Build an invoice with enough items to need several pages. */
function longInvoice(bool $pagination): Invoice
{
    $invoice = Invoice::make()->withPagination($pagination);
    foreach (range(1, 120) as $i) {
        $invoice->addItem("Item $i", 1.5, 2, $i);
    }

    return $invoice;
}
