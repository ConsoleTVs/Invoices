<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Enums;

use ConsoleTVs\Invoices\Support\Translate;

/**
 * Ready made status stamps, printed as a rotated watermark across the page.
 *
 * Use these instead of a free text stamp when the word must follow the invoice
 * locale: the label is translated at render time from `invoices::invoice.stamps.*`.
 *
 * Example:
 *
 *     Invoice::make()->stamp(Stamp::Paid); // same as ->paid()
 */
enum Stamp: string
{
    case Paid = 'paid';
    case Void = 'void';

    /** The translated, upper case word printed on the page (`PAID`, `PAGADA`, ...). */
    public function label(): string
    {
        return Translate::label('stamps.'.$this->value);
    }
}
