<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\UnknownTaxType;
use ConsoleTVs\Invoices\Support\Money;

/**
 * A named tax: a percentage of the subtotal or a fixed amount.
 *
 * Example:
 *
 *     TaxRate::percentage('VAT', 21);
 *     TaxRate::fixed('Handling', '2.50');
 *     new TaxRate('VAT', 21, 'percentage');
 */
final readonly class TaxRate
{
    /**
     * The rate as a plain decimal string: `'21'` means 21% or a fixed amount, depending on [$type].
     *
     * @var numeric-string
     */
    public string $rate;

    public TaxType $type;

    /**
     * @param  int|float|string  $rate  a percentage, or an amount for [TaxType::Fixed].
     * @param  TaxType|string  $type  a case or its value (`percentage`, `fixed`).
     *
     * @throws Exceptions\InvalidNumber when the rate is not a plain number.
     * @throws Exceptions\UnknownTaxType when the type is not valid.
     */
    public function __construct(public string $name, int|float|string $rate, TaxType|string $type = TaxType::Percentage)
    {
        $this->rate = Money::parse($rate, 'tax rate');
        $this->type = TaxType::fromInput($type);
    }

    /** A rate that is a percentage of the invoice subtotal. */
    public static function percentage(string $name, int|float|string $rate): self
    {
        return new self($name, $rate, TaxType::Percentage);
    }

    /** A rate that is a fixed amount in the invoice currency. */
    public static function fixed(string $name, int|float|string $amount): self
    {
        return new self($name, $amount, TaxType::Fixed);
    }

    /**
     * Build a rate from an array, as found in `config('invoices.tax_rates')`:
     * `name` (a non-string counts as empty), `tax` (or `rate`) and `tax_type`
     * (or `type`, default `percentage`).
     *
     * @param  array<array-key, mixed>  $data
     *
     * @throws Exceptions\InvalidNumber when the rate is not a plain number.
     * @throws Exceptions\UnknownTaxType when the type is not valid.
     */
    public static function fromArray(array $data): self
    {
        $name = $data['name'] ?? '';
        $type = $data['type'] ?? $data['tax_type'] ?? TaxType::Percentage;

        return new self(
            name: is_string($name) ? $name : '',
            rate: Money::parse($data['rate'] ?? $data['tax'] ?? 0, 'tax rate'),
            type: is_string($type) || $type instanceof TaxType ? $type : throw UnknownTaxType::for(get_debug_type($type)),
        );
    }
}
