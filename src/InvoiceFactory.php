<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

/**
 * Creates invoices wired to the container's [PdfRenderer].
 *
 * Bound in the container by [InvoicesServiceProvider] and exposed through the
 * [Facades\Invoice] facade. Type-hint it where you want to make invoices without
 * a static call, or bind your own subclass to change how they are built.
 *
 * Example:
 *
 *     public function __construct(private InvoiceFactory $invoices) {}
 *
 *     $invoice = $this->invoices->make('Credit note');
 */
class InvoiceFactory
{
    public function __construct(protected PdfRenderer $renderer) {}

    /** Start a new invoice with the config defaults. */
    public function make(string $name = 'Invoice'): Invoice
    {
        return new Invoice($name, $this->renderer);
    }
}
