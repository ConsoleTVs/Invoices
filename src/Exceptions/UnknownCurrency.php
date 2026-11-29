<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/** The currency code is not in `resources/currencies.json`. */
class UnknownCurrency extends InvalidArgumentException
{
    public static function for(string $code): self
    {
        return new self("Unknown invoice currency [{$code}].");
    }
}
