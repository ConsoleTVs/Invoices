<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Enums;

use ConsoleTVs\Invoices\Exceptions\UnknownTaxType;

/**
 * How a [\ConsoleTVs\Invoices\TaxRate] turns its rate into money.
 *
 * Example:
 *
 *     TaxType::fromInput('percentage'); // TaxType::Percentage
 */
enum TaxType: string
{
    /** The rate is a percentage of the invoice subtotal (`21` means 21%). */
    case Percentage = 'percentage';

    /** The rate is a fixed amount in the invoice currency, added as is. */
    case Fixed = 'fixed';

    /**
     * Resolve a case from an enum instance or its string value, which is what
     * config files and legacy arrays contain.
     *
     * @throws UnknownTaxType when the string is not a case value.
     */
    public static function fromInput(self|string $type): self
    {
        return $type instanceof self ? $type : (self::tryFrom($type) ?? throw UnknownTaxType::for($type));
    }
}
