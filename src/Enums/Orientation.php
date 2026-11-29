<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Enums;

use ConsoleTVs\Invoices\Exceptions\InvalidOrientation;

/**
 * Page orientation handed to dompdf.
 *
 * Example:
 *
 *     Invoice::make()->paper(Paper::A4, Orientation::Landscape);
 */
enum Orientation: string
{
    case Portrait = 'portrait';
    case Landscape = 'landscape';

    /**
     * Resolve a case from an enum instance or its string value (config files
     * and user input).
     *
     * @throws InvalidOrientation when the string is not a case value.
     */
    public static function fromInput(self|string $orientation): self
    {
        return $orientation instanceof self ? $orientation : (self::tryFrom($orientation) ?? throw InvalidOrientation::for($orientation));
    }
}
