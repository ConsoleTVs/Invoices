<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/** The text direction is neither `ltr` nor `rtl`. */
class InvalidDirection extends InvalidArgumentException
{
    public static function for(string $direction): self
    {
        return new self("Unknown text direction [{$direction}]; use 'ltr' or 'rtl'.");
    }
}
