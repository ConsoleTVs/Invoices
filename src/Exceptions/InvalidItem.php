<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/** An item could not be built from the given arguments or array. */
class InvalidItem extends InvalidArgumentException
{
    public static function missing(string $key): self
    {
        return new self("An invoice item needs a [{$key}].");
    }
}
