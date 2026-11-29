<?php
/**
  * This file is part of consoletvs/invoices.
  *
  * (c) Erik Campobadal <soc@erik.cat>
  *
  * For the full copyright and license information, please view the LICENSE
  * file that was distributed with this source code.
  */

namespace ConsoleTVs\Invoices\Traits;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * This is the Setters trait.
 *
 * @author Erik Campobadal <soc@erik.cat>
 */
trait Setters
{
    /**
     * Set the invoice name.
     *
     * @method name
     *
     * @param string $name
     *
     * @return self
     */
    public function name($name)
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Set the invoice number.
     *
     * @method number
     *
     * @param int $number
     *
     * @return self
     */
    public function number($number)
    {
        $this->number = $number;

        return $this;
    }

    /**
     * Set the invoice decimal precision.
     *
     * @method decimals
     *
     * @param int $decimals
     *
     * @return self
     */
    public function decimals($decimals)
    {
        $this->decimals = $decimals;

        // Line totals are stored when the item is added; re-derive them so
        // calling decimals() after addItem() still produces numbers that add up.
        $this->items->each(function ($item) {
            $item->put('totalPrice', $this->formatMoney($this->lineTotal($item['price'], $item['amount'])));
        });

        return $this;
    }

    /**
     * Set the invoice logo URL.
     *
     * @method logo
     *
     * @param string $logo_url
     *
     * @return self
     */
    public function logo($logo_url)
    {
        $this->logo = $logo_url;

        return $this;
    }

    /**
     * Set the invoice date.
     *
     * @method date
     *
     * @param DateTimeInterface $date any date object; converted to Carbon.
     *
     * @return self
     */
    public function date(DateTimeInterface $date)
    {
        $this->date = Carbon::instance($date);

        return $this;
    }

    /**
     * Set the invoice notes.
     *
     * @method notes
     *
     * @param string $notes
     *
     * @return self
     */
    public function notes($notes)
    {
        $this->notes = $notes;

        return $this;
    }

    /**
     * Set the invoice business details.
     *
     * @method business
     *
     * @param array $details
     *
     * @return self
     */
    public function business($details)
    {
        $this->business_details = Collection::make($details);

        return $this;
    }

    /**
     * Set the invoice customer details.
     *
     * @method customer
     *
     * @param array $details
     *
     * @return self
     */
    public function customer($details)
    {
        $this->customer_details = Collection::make($details);

        return $this;
    }

    /**
     * Set the invoice currency.
     *
     * @method currency
     *
     * @param string $currency
     *
     * @return self
     */
    public function currency($currency)
    {
        $this->currency = $currency;

        return $this;
    }

    /**
     * Set the invoice footnote.
     *
     * @method footnote
     *
     * @param string $footnote
     *
     * @return self
     */
    public function footnote($footnote)
    {
        $this->footnote = $footnote;

        return $this;
    }

    /**
     * Set the invoice due date.
     *
     * @method due_date
     *
     * @param DateTimeInterface|null $due_date any date object (converted to
     *                                         Carbon), or null to remove the due date.
     *
     * @return self
     */
    public function due_date(?DateTimeInterface $due_date = null)
    {
        $this->due_date = $due_date === null ? null : Carbon::instance($due_date);
        return $this;
    }

    /**
     * Show/hide the invoice pagination.
     *
     * @method with_pagination
     *
     * @param boolean $with_pagination
     *
     * @return self
     */
    public function with_pagination($with_pagination)
    {
        $this->with_pagination = $with_pagination;
        return $this;
    }

    /**
     * Duplicate the header on each page.
     *
     * @method duplicate_header
     *
     * @param boolean $duplicate_header
     *
     * @return self
     */
    public function duplicate_header($duplicate_header)
    {
        $this->duplicate_header = $duplicate_header;
        return $this;
    }

    /**
     * Set the paper size and orientation used for the PDF.
     *
     * Example:
     *
     *     Invoice::make()->paper('a4');
     *     Invoice::make()->paper('a4', 'landscape');
     *
     * @method paper
     *
     * @param string|array $size        a dompdf paper name (`a4`, `letter`, ...) or a `[0, 0, w, h]` array in points.
     * @param string       $orientation `portrait` or `landscape`.
     *
     * @return self
     */
    public function paper($size, $orientation = 'portrait')
    {
        $this->paper = $size;
        $this->orientation = $orientation;

        return $this;
    }

    /**
     * Replace all the tax rates of this invoice.
     *
     * Each rate is an array with `name`, `tax` and `tax_type` (`percentage`
     * or `fixed`). Pass an empty array to remove the config default rate.
     *
     * Example:
     *
     *     $invoice->taxRates([
     *         ['name' => 'VAT', 'tax' => 21, 'tax_type' => 'percentage'],
     *         ['name' => 'Shipping', 'tax' => 5, 'tax_type' => 'fixed'],
     *     ]);
     *
     * @method taxRates
     *
     * @param array $rates
     *
     * @return self
     */
    public function taxRates(array $rates)
    {
        $this->tax_rates = [];

        foreach ($rates as $rate) {
            $this->taxRate($rate['name'] ?? '', $rate['tax'] ?? 0, $rate['tax_type'] ?? 'percentage');
        }

        return $this;
    }

    /**
     * Snake case alias of [taxRates()].
     *
     * @method tax_rates
     *
     * @param array $rates
     *
     * @return self
     */
    public function tax_rates(array $rates)
    {
        return $this->taxRates($rates);
    }

    /**
     * Add one tax rate to the ones already present. The config's placeholder
     * rate (empty name and zero tax, see [isPlaceholderTaxRate()]) is dropped
     * first; real configured rates stay.
     *
     * Example:
     *
     *     $invoice->taxRate('VAT', 21);
     *     $invoice->taxRate('Handling', 2.5, 'fixed');
     *
     * @method taxRate
     *
     * @param string           $name
     * @param int|float|string $tax  a percentage, or a fixed amount.
     * @param string           $type `percentage` or `fixed`.
     *
     * @throws InvalidArgumentException when the type is neither `percentage` nor `fixed`.
     *
     * @return self
     */
    public function taxRate(string $name, $tax, string $type = 'percentage')
    {
        if (! in_array($type, ['percentage', 'fixed'], true)) {
            throw new InvalidArgumentException("Unknown tax type [$type]; use 'percentage' or 'fixed'.");
        }

        // Drop the shipped config placeholder (empty name, 0 tax) so the first
        // real rate is not displayed next to a blank 0.00 row.
        $this->tax_rates = array_values(array_filter(
            $this->tax_rates,
            fn ($rate) => ! $this->isPlaceholderTaxRate($rate)
        ));

        $this->tax_rates[] = ['name' => $name, 'tax' => $tax, 'tax_type' => $type];

        return $this;
    }
}
