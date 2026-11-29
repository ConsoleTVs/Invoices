<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/** The paper orientation is neither `portrait` nor `landscape`. */
class InvalidOrientation extends InvalidArgumentException
{
    public static function for(string $orientation): self
    {
        return new self("Unknown paper orientation [{$orientation}]; use 'portrait' or 'landscape'.");
    }
}
