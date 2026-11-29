<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Enums;

use ConsoleTVs\Invoices\Support\Translate;

/**
 * The kind of document an [\ConsoleTVs\Invoices\Invoice] is.
 *
 * The type only changes wording: the default heading and the label of the due
 * date (a quote says "Valid until"). The calculations are identical for every
 * type. Labels are translated at render time from `invoices::invoice.types.*`.
 *
 * Example:
 *
 *     Invoice::make()->type(DocumentType::Quote);
 *     Invoice::quote(); // same thing
 */
enum DocumentType: string
{
    case Invoice = 'invoice';
    case Quote = 'quote';
    case Receipt = 'receipt';
    case CreditNote = 'credit_note';
    case Proforma = 'proforma';

    /** The translated name of the type, used as the heading when the invoice has no explicit name. */
    public function label(): string
    {
        return Translate::label('types.'.$this->value);
    }

    /** The translated label of the issue date: "Payment date" for receipts, "Date" for everything else. */
    public function dateLabel(): string
    {
        return Translate::label($this === self::Receipt ? 'payment_date' : 'date');
    }

    /** The translated label of the due date: "Valid until" for quotes, "Due date" for everything else. */
    public function dueDateLabel(): string
    {
        return Translate::label($this === self::Quote ? 'valid_until' : 'due_date');
    }
}
