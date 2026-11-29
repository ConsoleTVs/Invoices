<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/** A tax rate type is neither `percentage` nor `fixed`. */
class UnknownTaxType extends InvalidArgumentException
{
    public static function for(string $type): self
    {
        return new self("Unknown tax type [{$type}]; use 'percentage' or 'fixed'.");
    }
}
