<?php
/**
  * This file is part of consoletvs/invoices.
  *
  * (c) Erik Campobadal <soc@erik.cat>
  *
  * For the full copyright and license information, please view the LICENSE
  * file that was distributed with this source code.
  */

namespace ConsoleTVs\Invoices\Classes;

use Carbon\Carbon;
use ConsoleTVs\Invoices\Traits\Setters;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * This is the Invoice class.
 *
 * @author Erik Campobadal <soc@erik.cat>
 */
class Invoice
{
    use Setters;

    /**
     * Invoice name.
     *
     * @var string
     */
    public $name;

    /**
     * Invoice template.
     *
     * @var string
     */
    public $template;

    /**
     * Invoice item collection.
     *
     * @var Illuminate\Support\Collection
     */
    public $items;

    /**
     * Invoice currency.
     *
     * @var string
     */
    public $currency;

    /**
     * Invoice number.
     *
     * @var int
     */
    public $number = null;

    /**
     * Invoice decimal precision.
     *
     * @var int
     */
    public $decimals;

    /**
     * Invoice logo.
     *
     * @var string
     */
    public $logo;

    /**
     * Invoice Logo Height.
     *
     * @var int
     */
    public $logo_height;

    /**
     * Invoice Date.
     *
     * @var Carbon\Carbon
     */
    public $date;

    /**
     * Invoice Notes.
     *
     * @var string
     */
    public $notes;

    /**
     * Invoice Business Details.
     *
     * @var array
     */
    public $business_details;

    /**
     * Invoice Customer Details.
     *
     * @var array
     */
    public $customer_details;

    /**
     * Invoice Footnote.
     *
     * @var array
     */
    public $footnote;

    /**
     * Invoice Tax Rates Default.
     *
     * @var array
     */
    public $tax_rates;

    /**
     * Invoice Due Date.
     *
     * @var Carbon\Carbon
     */
    public $due_date = null;

    /**
     * Invoice pagination.
     *
     * @var boolean
     */
    public $with_pagination;

    /**
     * Invoice header duplication.
     *
     * @var boolean
     */
    public $duplicate_header;

    /**
     * Paper size handed to dompdf (for example `letter`, `a4` or `[0, 0, 595, 842]`).
     *
     * @var string|array
     */
    public $paper;

    /**
     * Paper orientation, `portrait` or `landscape`.
     *
     * @var string
     */
    public $orientation;

    /**
     * Memoized, decoded contents of Currencies.json, shared by all invoices.
     *
     * @var \stdClass|null
     */
    private static $currencies = null;

    /**
     * Scale used for intermediate bcmath results before rounding. It only has
     * to exceed the decimals of the operands so products and quotients stay exact.
     */
    private const WORKING_SCALE = 30;

    /**
     * Stores the PDF object.
     *
     * @var Dompdf\Dompdf
     */
    private $pdf;

    /**
     * Create a new invoice instance.
     *
     * @method __construct
     *
     * @param string $name
     */
    public function __construct($name = 'Invoice')
    {
        $this->name = $name;
        $this->template = 'default';
        $this->items = Collection::make([]);
        $this->currency = config('invoices.currency');
        $this->decimals = config('invoices.decimals');
        $this->logo = config('invoices.logo');
        $this->logo_height = config('invoices.logo_height');
        $this->date = Carbon::now();
        $this->business_details = Collection::make(config('invoices.business_details'));
        $this->customer_details = Collection::make([]);
        $this->footnote = config('invoices.footnote');
        $this->tax_rates = config('invoices.tax_rates');
        $this->due_date = config('invoices.due_date') != null ? Carbon::parse(config('invoices.due_date')) : null;
        $this->with_pagination = config('invoices.with_pagination');
        $this->duplicate_header = config('invoices.duplicate_header');
        $this->paper = config('invoices.paper', 'letter');
        $this->orientation = config('invoices.orientation', 'portrait');
    }

    /**
     * Return a new instance of Invoice.
     *
     * @method make
     *
     * @param string $name
     *
     * @return ConsoleTVs\Invoices\Classes\Invoice
     */
    public static function make($name = 'Invoice')
    {
        return new self($name);
    }

    /**
     * Select template for invoice.
     *
     * @method template
     *
     * @param string $template
     *
     * @return self
     */
    public function template($template = 'default')
    {
        $this->template = $template;

        return $this;
    }

    /**
     * Adds an item to the invoice.
     *
     * The price and amount may be ints, floats or plain decimal strings
     * (`'10.25'`); they are normalized to plain decimal strings so floats whose
     * string form is scientific notation (`1.0E-5`) behave. The line total is
     * rounded half-up to the invoice decimals right here, and that rounded value
     * is what the subtotal sums, so the displayed numbers always add up.
     *
     * The quantity is stored under `amount`; `ammount` (the 1.x misspelling) is
     * kept as an alias key so templates published from 1.x keep working.
     *
     * Example:
     *
     *     Invoice::make()->addItem('Widget', 10.25, 2, 'SKU-1', 'img/widget.png');
     *
     * @method addItem
     *
     * @param string           $name
     * @param int|float|string $price
     * @param int|float|string $amount
     * @param string           $id
     * @param string|null      $imageUrl absolute URL, data URI, or a path relative to public_path()
     *
     * @throws InvalidArgumentException when the price or amount is not numeric (e.g. '8,333.325').
     *
     * @return self
     */
    public function addItem($name, $price, $amount = 1, $id = '-', $imageUrl = null)
    {
        $price = self::normalizeNumber($price, 'price');
        $amount = self::normalizeNumber($amount, 'amount');

        $this->items->push(Collection::make([
            'name'       => $name,
            'price'      => $price,
            'amount'     => $amount,
            'ammount'    => $amount,
            'totalPrice' => $this->formatMoney($this->lineTotal($price, $amount)),
            'id'         => $id,
            'imageUrl'   => $imageUrl,
        ]));

        return $this;
    }

    /**
     * Pop the last invoice item.
     *
     * @method popItem
     *
     * @return self
     */
    public function popItem()
    {
        $this->items->pop();

        return $this;
    }

    /**
     * Return the currency object (symbol, name, code, ...) from Currencies.json.
     *
     * The file is decoded once per process and cached, as templates call this
     * several times per row.
     *
     * Example:
     *
     *     Invoice::make()->currency('USD')->formatCurrency()->symbol; // "$"
     *
     * @method formatCurrency
     *
     * @throws InvalidArgumentException when the currency code is unknown.
     *
     * @return \stdClass
     */
    public function formatCurrency()
    {
        self::$currencies ??= json_decode(file_get_contents(__DIR__.'/../Currencies.json'));

        $currency = $this->currency;

        if (! is_string($currency) || ! isset(self::$currencies->$currency)) {
            throw new InvalidArgumentException(
                'Unknown invoice currency ['.(is_scalar($currency) ? $currency : gettype($currency)).'].'
            );
        }

        return self::$currencies->$currency;
    }

    /**
     * Format a date with the `date_format` config (an isoFormat string).
     *
     * Any DateTimeInterface is accepted so templates do not depend on Carbon.
     *
     * @method formatDate
     *
     * @param DateTimeInterface $date
     *
     * @return string
     */
    public function formatDate(DateTimeInterface $date)
    {
        return Carbon::instance($date)->isoFormat(config('invoices.date_format', 'dddd D MMMM YYYY'));
    }

    /**
     * Format a monetary value with the invoice decimals (rounded half-up, `,`
     * as thousands separator, `.` as decimal point).
     *
     * @method formatMoney
     *
     * @param int|float|string $value
     *
     * @throws InvalidArgumentException when the value is not numeric.
     *
     * @return string
     */
    public function formatMoney($value)
    {
        return number_format((float) $this->round(self::normalizeNumber($value, 'value')), (int) $this->decimals);
    }

    /**
     * Return the non-empty lines of a business/customer details panel, in
     * display order: name, `ID: ...`, phone, location and `zip city country`.
     *
     * @method detailLines
     *
     * @param Collection $details
     *
     * @return string[]
     */
    public function detailLines(Collection $details)
    {
        $lines = [
            $details->get('name'),
            $details->get('id') ? 'ID: '.$details->get('id') : null,
            $details->get('phone'),
            $details->get('location'),
            trim($details->get('zip').' '.$details->get('city').' '.$details->get('country')),
        ];

        return array_values(array_filter($lines, fn ($line) => $line !== null && trim((string) $line) !== ''));
    }

    /**
     * Resolve an image reference to something dompdf can load without an HTTP
     * round trip to the application itself.
     *
     * Absolute http(s) and data URLs are returned unchanged; an existing local
     * file is returned as is; a relative path is resolved against public_path()
     * (never outside of it). Anything else falls back to `url($path)`.
     *
     * @method resolveImageUrl
     *
     * @param string|null $url
     *
     * @return string|null
     */
    public function resolveImageUrl($url)
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $url) || str_starts_with($url, 'data:')) {
            return $url;
        }

        if (is_file($url)) {
            return $url;
        }

        $public = realpath(public_path());
        $local = realpath(public_path(ltrim(parse_url($url, PHP_URL_PATH) ?: $url, '/')));

        if ($public !== false && $local !== false && is_file($local) && str_starts_with($local, $public.DIRECTORY_SEPARATOR)) {
            return $local;
        }

        return url($url);
    }

    /**
     * Return the subtotal: the sum of the (already rounded) line totals.
     *
     * @method subTotalPrice
     *
     * @return string plain decimal string with exactly `decimals` digits.
     */
    private function subTotalPrice()
    {
        return array_reduce($this->items->all(), function ($carry, $item) {
            return bcadd($carry, $this->lineTotal($item['price'], $item['amount']), (int) $this->decimals);
        }, bcadd('0', '0', (int) $this->decimals));
    }

    /**
     * Return formatted sub total price.
     *
     * @method subTotalPriceFormatted
     *
     * @return string
     */
    public function subTotalPriceFormatted()
    {
        return $this->formatMoney($this->subTotalPrice());
    }

    /**
     * Return the total invoice price: subtotal plus every (rounded) tax.
     *
     * @method totalPrice
     *
     * @return string plain decimal string with exactly `decimals` digits.
     */
    private function totalPrice()
    {
        return bcadd($this->subTotalPrice(), $this->taxPrice(), (int) $this->decimals);
    }

    /**
     * Return formatted total price.
     *
     * @method totalPriceFormatted
     *
     * @return string
     */
    public function totalPriceFormatted()
    {
        return $this->formatMoney($this->totalPrice());
    }

    /**
     * Compute the amount of one tax rate, or of all of them when none is given.
     *
     * A `percentage` tax is round(subtotal * rate / 100); a `fixed` tax is the
     * given value rounded. Each tax is rounded on its own, so the sum of the
     * displayed tax rows is exactly the displayed tax total.
     *
     * @method taxPrice
     *
     * @param object|array|null $tax_rate a rate with `tax` and `tax_type`, or null for the sum of all rates.
     *
     * @return string plain decimal string with exactly `decimals` digits.
     */
    private function taxPrice($tax_rate = null)
    {
        $decimals = (int) $this->decimals;

        if ($tax_rate === null) {
            return array_reduce($this->tax_rates, fn ($carry, $rate) => bcadd($carry, $this->taxPrice($rate), $decimals), bcadd('0', '0', $decimals));
        }

        $tax_rate = (object) $tax_rate;
        $tax = self::normalizeNumber($tax_rate->tax, 'tax');

        if ($tax_rate->tax_type == 'percentage') {
            $tax = bcdiv(bcmul($this->subTotalPrice(), $tax, self::WORKING_SCALE), '100', self::WORKING_SCALE);
        }

        return $this->round($tax);
    }

    /**
     * Return formatted tax.
     *
     * @method taxPriceFormatted
     *
     * @param object|array $tax_rate a rate with `tax` and `tax_type`.
     *
     * @return string
     */
    public function taxPriceFormatted($tax_rate)
    {
        return $this->formatMoney($this->taxPrice($tax_rate));
    }

    /**
     * Generate the PDF.
     *
     * @method generate
     *
     * @return self
     */
    private function generate()
    {
        $this->pdf = PDF::generate($this, $this->template);

        return $this;
    }

    /**
     * Downloads the generated PDF.
     *
     * @method download
     *
     * @param string $name
     *
     * @return response
     */
    public function download($name = 'invoice')
    {
        $this->generate();

        return $this->pdf->stream($name);
    }

    /**
     * Save the generated PDF to a filesystem disk.
     *
     * Example:
     *
     *     $invoice->save('invoices/2026-001.pdf', 's3');
     *
     * @method save
     *
     * @param string      $name file path inside the disk.
     * @param string|null $disk disk name; null uses the default disk.
     *
     * @return bool whether the disk accepted the write.
     */
    public function save($name = 'invoice.pdf', $disk = null)
    {
        return Storage::disk($disk)->put($name, $this->generate()->pdf->output());
    }

    /**
     * Show the PDF in the browser.
     *
     * @method show
     *
     * @param string $name
     *
     * @return response
     */
    public function show($name = 'invoice')
    {
        $this->generate();

        return $this->pdf->stream($name, ['Attachment' => false]);
    }

    /**
     * Return true if at least one item has an image, i.e. whether the image
     * column should be displayed.
     *
     * @method shouldDisplayImageColumn
     *
     * @return bool
     */
    public function shouldDisplayImageColumn()
    {
        foreach ($this->items as $item) {
            if ($item['imageUrl'] != null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return true if at least one item has a real id, so the ID column is shown.
     * Empty ids and the default placeholder `'-'` count as no id.
     *
     * @method shouldDisplayIdColumn
     *
     * @return bool
     */
    public function shouldDisplayIdColumn()
    {
        foreach ($this->items as $item) {
            if ($item['id'] !== null && $item['id'] !== '' && $item['id'] !== '-') {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a tax rate is the shipped config placeholder: an empty name and a
     * zero tax. Such a rate contributes nothing, so templates skip it and
     * [taxRate()] discards it.
     *
     * @method isPlaceholderTaxRate
     *
     * @param array|object $tax_rate a rate with `name` and `tax`.
     *
     * @return bool
     */
    public function isPlaceholderTaxRate($tax_rate)
    {
        $tax_rate = (array) $tax_rate;

        return trim((string) ($tax_rate['name'] ?? '')) === '' && (float) ($tax_rate['tax'] ?? 0) == 0;
    }

    /**
     * Line total: round(price * amount), the single rounding point of a line.
     *
     * @param string $price  normalized decimal string.
     * @param string $amount normalized decimal string.
     *
     * @return string
     */
    private function lineTotal($price, $amount)
    {
        return $this->round(bcmul($price, $amount, self::WORKING_SCALE));
    }

    /**
     * Round a plain decimal string half-up (away from zero) to the invoice
     * decimals. bcmath only truncates, so half a unit of the last digit is added
     * (or subtracted for negatives) before truncating.
     *
     * @param string $value plain decimal string.
     *
     * @return string decimal string with exactly `decimals` digits.
     */
    private function round($value)
    {
        $decimals = (int) $this->decimals;
        $half = '0.'.str_repeat('0', $decimals).'5';

        return $value[0] === '-' ? bcsub($value, $half, $decimals) : bcadd($value, $half, $decimals);
    }

    /**
     * Normalize a numeric input to a plain decimal string bcmath can use.
     *
     * Ints and floats (including ones that stringify as `1.0E-5`) and numeric
     * strings are accepted; everything else, notably strings with thousands
     * separators such as '8,333.325', is rejected rather than silently
     * misread.
     *
     * @param mixed  $value
     * @param string $field name used in the exception message.
     *
     * @throws InvalidArgumentException when the value is not numeric.
     *
     * @return string
     */
    private static function normalizeNumber($value, $field)
    {
        if (is_string($value) && preg_match('/^[+-]?(\d+(\.\d+)?|\.\d+)$/', trim($value))) {
            $value = ltrim(trim($value), '+');

            return $value[0] === '.' ? '0'.$value : (str_starts_with($value, '-.') ? '-0'.substr($value, 1) : $value);
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if ((is_float($value) || is_string($value)) && is_numeric($value) && is_finite((float) $value)) {
            $plain = sprintf('%.14F', (float) $value);

            return str_contains($plain, '.') ? rtrim(rtrim($plain, '0'), '.') : $plain;
        }

        throw new InvalidArgumentException(
            'The invoice item '.$field.' ['.(is_scalar($value) ? $value : gettype($value)).'] is not a plain number; use e.g. 8333.325 without thousands separators.'
        );
    }
}
