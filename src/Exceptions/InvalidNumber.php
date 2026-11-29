<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/**
 * A price, quantity, rate or amount is not a plain decimal number.
 *
 * Thousands separators (`'8,333.325'`) are rejected on purpose: guessing between
 * a decimal comma and a thousands comma silently misprices an invoice.
 */
class InvalidNumber extends InvalidArgumentException
{
    /**
     * @param  string  $field  what was being parsed, for the message (`price`, `quantity`, ...).
     */
    public static function for(string $field, mixed $value): self
    {
        $shown = is_scalar($value) ? (string) $value : get_debug_type($value);

        return new self("The invoice {$field} [{$shown}] is not a plain number; use e.g. 8333.325 without thousands separators.");
    }
}
