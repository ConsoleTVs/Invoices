<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Facades;

use ConsoleTVs\Invoices\InvoiceFactory;
use Illuminate\Support\Facades\Facade;

/**
 * Facade over [InvoiceFactory], import it with `use ConsoleTVs\Invoices\Facades\Invoice;`. No global
 * alias is registered, so it cannot clash with an application's own `Invoice` model.
 *
 * Example:
 *
 *     Invoice::make()->addItem('Widget', 10)->save('invoice.pdf');
 *
 * @method static \ConsoleTVs\Invoices\Invoice make(string $name = 'Invoice') Start a new invoice with the config defaults.
 *
 * @see InvoiceFactory
 */
class Invoice extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return InvoiceFactory::class;
    }
}
