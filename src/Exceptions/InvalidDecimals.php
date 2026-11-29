<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/** The invoice decimal precision is outside the supported range. */
class InvalidDecimals extends InvalidArgumentException
{
    public static function for(int $decimals, int $max): self
    {
        return new self("The invoice decimals must be between 0 and {$max}, {$decimals} given.");
    }
}
