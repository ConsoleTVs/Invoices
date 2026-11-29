<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Enums;

use ConsoleTVs\Invoices\Exceptions\InvalidDirection;

/**
 * Text direction of the document. `Rtl` mirrors the layout and sets `dir="rtl"`.
 *
 * Example:
 *
 *     Invoice::make()->direction(Direction::Rtl);
 *     Invoice::make()->direction('rtl');
 */
enum Direction: string
{
    case Ltr = 'ltr';
    case Rtl = 'rtl';

    /**
     * Resolve a case from an enum instance or its string value.
     *
     * @throws InvalidDirection when the string is not a case value.
     */
    public static function fromInput(self|string $direction): self
    {
        return $direction instanceof self ? $direction : (self::tryFrom($direction) ?? throw InvalidDirection::for($direction));
    }
}
