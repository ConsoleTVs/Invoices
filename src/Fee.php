<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use ConsoleTVs\Invoices\Exceptions\InvalidAdjustment;
use ConsoleTVs\Invoices\Support\Money;

/**
 * A named fixed charge on top of the items, such as delivery or handling.
 *
 * A taxable fee is part of the tax base (taxes are calculated on it); a non
 * taxable one is added after the taxes. See [Invoice::total()] for the exact order.
 *
 * Example:
 *
 *     new Fee('Delivery', 4.90);
 *     new Fee('Deposit', 20, taxable: false);
 */
final readonly class Fee
{
    /**
     * The amount as a plain decimal string, in the invoice currency.
     *
     * @var numeric-string
     */
    public string $amount;

    /**
     * @param  int|float|string  $amount  not negative.
     * @param  bool  $taxable  whether the fee is part of the tax base.
     *
     * @throws Exceptions\InvalidNumber when the amount is not a plain number.
     * @throws InvalidAdjustment when the amount is negative.
     */
    public function __construct(public string $name, int|float|string $amount, public bool $taxable = true)
    {
        $this->amount = Money::parse($amount, 'fee');

        if (bccomp($this->amount, '0') < 0) {
            throw InvalidAdjustment::negative('fee', $this->amount);
        }
    }
}
