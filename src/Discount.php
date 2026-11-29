<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\InvalidAdjustment;
use ConsoleTVs\Invoices\Support\Money;

/**
 * A named reduction of the invoice: a percentage of the subtotal or a fixed amount.
 *
 * Discounts are subtracted from the subtotal before any tax is calculated, see
 * [Invoice::taxBase()]. Every discount is calculated on the subtotal, not on the
 * result of the previous one. The value is always positive.
 *
 * Example:
 *
 *     Discount::percentage('Early payment', 10);
 *     Discount::fixed('Voucher', '5.00');
 */
final readonly class Discount
{
    /**
     * The value as a plain decimal string: `'10'` means 10% or a fixed amount, depending on [$type].
     *
     * @var numeric-string
     */
    public string $value;

    public TaxType $type;

    /**
     * @param  int|float|string  $value  a percentage, or an amount for [TaxType::Fixed]; not negative.
     * @param  TaxType|string  $type  a case or its value (`percentage`, `fixed`).
     *
     * @throws Exceptions\InvalidNumber when the value is not a plain number.
     * @throws InvalidAdjustment when the value is negative.
     * @throws Exceptions\UnknownTaxType when the type is not valid.
     */
    public function __construct(public string $name, int|float|string $value, TaxType|string $type = TaxType::Percentage)
    {
        $this->value = Money::parse($value, 'discount');
        $this->type = TaxType::fromInput($type);

        if (bccomp($this->value, '0') < 0) {
            throw InvalidAdjustment::negative('discount', $this->value);
        }
    }

    /** A discount that is a percentage of the invoice subtotal. */
    public static function percentage(string $name, int|float|string $value): self
    {
        return new self($name, $value, TaxType::Percentage);
    }

    /** A discount that is a fixed amount in the invoice currency. */
    public static function fixed(string $name, int|float|string $amount): self
    {
        return new self($name, $amount, TaxType::Fixed);
    }
}
