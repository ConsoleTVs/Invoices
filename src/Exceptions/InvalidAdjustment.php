<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/**
 * A discount or a fee is negative. Both are entered as positive amounts and the
 * invoice subtracts discounts and adds fees; a negative value would silently
 * do the opposite of what its name says.
 */
class InvalidAdjustment extends InvalidArgumentException
{
    /**
     * @param  string  $kind  `discount` or `fee`.
     * @param  string  $value  the offending plain decimal string.
     */
    public static function negative(string $kind, string $value): self
    {
        $opposite = $kind === 'discount' ? 'fee' : 'discount';

        return new self("The invoice {$kind} [{$value}] is negative; amounts are positive, use a {$opposite} for the opposite effect.");
    }
}
