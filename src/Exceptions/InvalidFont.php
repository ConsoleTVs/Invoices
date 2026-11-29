<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Exceptions;

use InvalidArgumentException;

/**
 * The font family name contains characters other than letters, digits, spaces,
 * dashes and underscores. The name is written into the template's CSS, so
 * anything else could break out of the declaration.
 */
class InvalidFont extends InvalidArgumentException
{
    public static function for(string $font): self
    {
        return new self("Invalid font family [{$font}]; use only letters, digits, spaces, dashes and underscores, e.g. 'DejaVu Sans'.");
    }
}
