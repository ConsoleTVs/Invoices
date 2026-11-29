<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use Carbon\CarbonImmutable;
use ConsoleTVs\Invoices\Enums\Orientation;
use ConsoleTVs\Invoices\Enums\Paper;
use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\InvalidDecimals;
use ConsoleTVs\Invoices\Exceptions\InvalidNumber;
use ConsoleTVs\Invoices\Support\Currencies;
use ConsoleTVs\Invoices\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use Illuminate\Support\Traits\Tappable;

/**
 * A PDF invoice, built fluently and rendered with dompdf.
 *
 * An invoice is a bag of state (parties, items, tax rates, currency, paper...)
 * plus the money calculations that turn it into totals. Every piece of state is
 * readable from templates as a public property (`$invoice->items`,
 * `$invoice->dueDate`) but can only be changed through the fluent setters, which
 * validate their input. The defaults come from `config/invoices.php`.
 *
 * All amounts are plain decimal strings and are rounded half-up to
 * [$decimals] at fixed points: each line total, each tax. Subtotal, tax total and
 * total are sums of rounded values, so the numbers on the PDF always add up. See
 * [Support\Money].
 *
 * The class is deliberately not final: extend it to add domain methods or to
 * bind your own subclass. State is `protected(set)`, so subclasses may assign
 * it. It also uses [Macroable], [Conditionable] and [Tappable]. Subclasses must
 * keep the constructor signature, since [make()] instantiates `static`.
 *
 * Example:
 *
 *     $invoice = Invoice::make()
 *         ->number(4021)
 *         ->customer(['name' => 'Jane Doe', 'city' => 'Manresa'])
 *         ->addItem('Widget', 10.25, 2, 'SKU-1')
 *         ->taxRate('VAT', 21)
 *         ->when($rush, fn (Invoice $invoice) => $invoice->notes('Rush order'));
 *
 *     $invoice->total();       // "24.81"
 *     $invoice->save('invoices/4021.pdf', 's3');
 *
 * @phpstan-consistent-constructor
 */
class Invoice
{
    use Conditionable;
    use Macroable;
    use Tappable;

    /** Heading printed on the document, e.g. `Invoice` or `Credit note`. */
    public protected(set) string $name;

    /** Name of the view, in the `invoices` namespace, that renders the document. */
    public protected(set) string $template = 'default';

    /**
     * The lines, in print order.
     *
     * @var list<Item>
     */
    public protected(set) array $items = [];

    /** Upper case ISO 4217 code, known to `resources/currencies.json`. */
    public protected(set) string $currency;

    /** Decimals kept by every rounding step and printed in amounts. */
    public protected(set) int $decimals;

    /** Invoice number, printed next to the name when set. */
    public protected(set) int|string|null $number = null;

    /** Logo URL, absolute path or path relative to `public_path()`; null prints no logo. */
    public protected(set) ?string $logo = null;

    /** Printed height of the logo, in CSS pixels. */
    public protected(set) int $logoHeight;

    /** Issue date. */
    public protected(set) CarbonImmutable $date;

    /** Date payment is due; null prints no due date. */
    public protected(set) ?CarbonImmutable $dueDate = null;

    public protected(set) ?string $notes = null;

    public protected(set) ?string $footnote = null;

    /** Who issues the invoice. */
    public protected(set) Party $business;

    /** Who the invoice is for. */
    public protected(set) Party $customer;

    /**
     * Taxes added on top of the subtotal, in print order.
     *
     * @var list<TaxRate>
     */
    public protected(set) array $taxRates = [];

    /** Whether "1 of 3" is drawn on multi page documents. */
    public protected(set) bool $withPagination;

    /** Whether the header repeats on every page. */
    public protected(set) bool $duplicateHeader;

    /**
     * Paper handed to dompdf: a paper name (`a4`) or `[0, 0, width, height]` in points.
     *
     * @var string|list<float>
     */
    public protected(set) string|array $paper;

    public protected(set) Orientation $orientation;

    /** Symbol of the invoice currency, e.g. `€`. */
    public string $currencySymbol {
        get => Currencies::symbol($this->currency);
    }

    /**
     * @param  PdfRenderer|null  $renderer  turns the invoice into a PDF; resolved
     *                                      from the container on first use when null.
     *
     * @throws Exceptions\UnknownCurrency when the configured currency is unknown.
     * @throws InvalidDecimals when the configured decimals are out of range.
     */
    public function __construct(string $name = 'Invoice', protected ?PdfRenderer $renderer = null)
    {
        $config = config();
        $logo = $config->get('invoices.logo');
        $dueDate = $config->get('invoices.due_date');
        $paper = $config->get('invoices.paper');
        $footnote = $config->get('invoices.footnote');
        // Configs published by 1.x ship a blank 0% placeholder rate; it adds nothing, so drop it.
        $rates = array_filter(
            array_map(TaxRate::fromArray(...), array_filter($config->array('invoices.tax_rates'), is_array(...))),
            fn (TaxRate $rate): bool => $rate->name !== '' || bccomp($rate->rate, '0') !== 0,
        );

        $this->name = $name;
        $this->date = CarbonImmutable::now();
        $this->currency($config->string('invoices.currency'))
            ->decimals($config->integer('invoices.decimals'))
            ->logo(is_string($logo) ? $logo : null, $config->integer('invoices.logo_height'))
            ->business($config->array('invoices.business_details'))
            ->customer([])
            ->footnote(is_string($footnote) ? $footnote : null)
            ->dueDate(is_string($dueDate) ? CarbonImmutable::parse($dueDate) : null)
            ->withPagination($config->boolean('invoices.with_pagination'))
            ->duplicateHeader($config->boolean('invoices.duplicate_header'))
            ->paper(is_string($paper) || is_array($paper) ? $paper : Paper::Letter, $config->string('invoices.orientation'))
            ->taxRates($rates);
    }

    /**
     * Start a new invoice with the defaults from the config.
     *
     * Example:
     *
     *     Invoice::make('Credit note')->addItem('Refund', -5);
     */
    public static function make(string $name = 'Invoice'): static
    {
        return new static($name);
    }

    /** Set the heading printed on the document. */
    public function name(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    /** Pick the view, in the `invoices` namespace, that renders the document. */
    public function template(string $template = 'default'): static
    {
        $this->template = $template;

        return $this;
    }

    /** Set the invoice number; null removes it. */
    public function number(int|string|null $number): static
    {
        $this->number = $number;

        return $this;
    }

    /**
     * Set the decimals kept by every rounding step and printed in amounts.
     *
     * Totals are derived from the items on demand, so this can be called before
     * or after adding items.
     *
     * @throws InvalidDecimals when outside `0` to [Money::MAX_DECIMALS].
     */
    public function decimals(int $decimals): static
    {
        if ($decimals < 0 || $decimals > Money::MAX_DECIMALS) {
            throw InvalidDecimals::for($decimals, Money::MAX_DECIMALS);
        }

        $this->decimals = $decimals;

        return $this;
    }

    /**
     * Set the logo and, optionally, its height.
     *
     * Example:
     *
     *     $invoice->logo('img/logo.png', 80);
     *     $invoice->logo(null); // no logo
     *
     * @param  string|null  $url  absolute URL, data URI, absolute file path or path relative to `public_path()`.
     * @param  int|null  $height  CSS pixels; null keeps the current height.
     */
    public function logo(?string $url, ?int $height = null): static
    {
        $this->logo = $url === '' ? null : $url;
        $this->logoHeight = $height ?? $this->logoHeight;

        return $this;
    }

    /** Set the issue date from any date object. */
    public function date(DateTimeInterface $date): static
    {
        $this->date = CarbonImmutable::instance($date);

        return $this;
    }

    /** Set the due date from any date object; null removes it. */
    public function dueDate(?DateTimeInterface $dueDate): static
    {
        $this->dueDate = $dueDate === null ? null : CarbonImmutable::instance($dueDate);

        return $this;
    }

    /** Set the notes printed next to the totals; null removes them. */
    public function notes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    /** Set the text printed at the end of the document; null or `''` removes it. */
    public function footnote(?string $footnote): static
    {
        $this->footnote = $footnote === '' ? null : $footnote;

        return $this;
    }

    /**
     * Set who issues the invoice.
     *
     * @param  Party|array<array-key, mixed>  $details  a [Party] or the array form of [Party::fromArray()].
     */
    public function business(Party|array $details): static
    {
        $this->business = $details instanceof Party ? $details : Party::fromArray($details);

        return $this;
    }

    /**
     * Set who the invoice is for.
     *
     * @param  Party|array<array-key, mixed>  $details  a [Party] or the array form of [Party::fromArray()].
     */
    public function customer(Party|array $details): static
    {
        $this->customer = $details instanceof Party ? $details : Party::fromArray($details);

        return $this;
    }

    /**
     * Set the currency.
     *
     * @param  string  $code  ISO 4217 code, case insensitive.
     *
     * @throws Exceptions\UnknownCurrency when the code is not in `resources/currencies.json`.
     */
    public function currency(string $code): static
    {
        $code = strtoupper($code);
        Currencies::symbol($code); // throws for unknown codes

        $this->currency = $code;

        return $this;
    }

    /** Show or hide "1 of 3" on multi page documents. */
    public function withPagination(bool $withPagination = true): static
    {
        $this->withPagination = $withPagination;

        return $this;
    }

    /** Repeat or stop repeating the header on every page. */
    public function duplicateHeader(bool $duplicateHeader = true): static
    {
        $this->duplicateHeader = $duplicateHeader;

        return $this;
    }

    /**
     * Set the paper size and orientation of the PDF.
     *
     * Example:
     *
     *     $invoice->paper(Paper::A4);
     *     $invoice->paper('a4', 'landscape');
     *     $invoice->paper([0, 0, 595, 842]);
     *
     * @param  Paper|string|array<array-key, mixed>  $size  a [Paper] case, any paper name known by dompdf, or `[0, 0, width, height]` in points.
     * @param  Orientation|string  $orientation  a case or `portrait` / `landscape`.
     *
     * @throws Exceptions\InvalidOrientation when the orientation is not valid.
     * @throws InvalidNumber when a custom size has a non numeric dimension.
     */
    public function paper(Paper|string|array $size, Orientation|string $orientation = Orientation::Portrait): static
    {
        $this->paper = match (true) {
            $size instanceof Paper => $size->value,
            is_array($size) => array_map(fn (mixed $dimension): float => is_numeric($dimension) ? (float) $dimension : throw InvalidNumber::for('paper size', $dimension), array_values($size)),
            default => strtolower($size),
        };
        $this->orientation = Orientation::fromInput($orientation);

        return $this;
    }

    /**
     * Replace all the tax rates.
     *
     * Example:
     *
     *     $invoice->taxRates([
     *         TaxRate::percentage('VAT', 21),
     *         ['name' => 'Shipping', 'tax' => 5, 'tax_type' => 'fixed'],
     *     ]);
     *     $invoice->taxRates([]); // no taxes
     *
     * @param  iterable<TaxRate|array<array-key, mixed>>  $rates  rates or their array form, see [TaxRate::fromArray()].
     */
    public function taxRates(iterable $rates): static
    {
        $this->taxRates = [];

        foreach ($rates as $rate) {
            $this->taxRates[] = $rate instanceof TaxRate ? $rate : TaxRate::fromArray($rate);
        }

        return $this;
    }

    /**
     * Add one tax rate after the existing ones.
     *
     * Example:
     *
     *     $invoice->taxRate('VAT', 21);
     *     $invoice->taxRate('Handling', 2.5, TaxType::Fixed);
     *     $invoice->taxRate(TaxRate::percentage('Levy', 1));
     *
     * @param  TaxRate|string  $name  a ready made rate, or the name of a new one.
     * @param  int|float|string  $rate  percentage or fixed amount; ignored when `$name` is a [TaxRate].
     * @param  TaxType|string  $type  ignored when `$name` is a [TaxRate].
     *
     * @throws InvalidNumber when the rate is not a plain number.
     * @throws Exceptions\UnknownTaxType when the type is not valid.
     */
    public function taxRate(TaxRate|string $name, int|float|string $rate = 0, TaxType|string $type = TaxType::Percentage): static
    {
        $this->taxRates[] = $name instanceof TaxRate ? $name : new TaxRate($name, $rate, $type);

        return $this;
    }

    /**
     * Add a line.
     *
     * Pass a ready made [Item], its array form ([Item::fromArray()]) or the
     * item's fields, in this order, as arguments.
     *
     * Example:
     *
     *     $invoice->addItem('Widget', 10.25, 2, 'SKU-1', 'img/widget.png');
     *     $invoice->addItem(new Item('Gadget', 3));
     *     $invoice->addItem(['name' => 'Gizmo', 'price' => '4.10', 'quantity' => 3]);
     *
     * @param  Item|string|array<array-key, mixed>  $item  an item, its array form or its name.
     * @param  int|float|string|null  $price  required when `$item` is a name.
     * @param  string|null  $imageUrl  absolute URL, data URI, or a path relative to `public_path()`.
     *
     * @throws InvalidNumber when the price or quantity is not a plain number.
     * @throws Exceptions\InvalidItem when an array lacks `name` or `price`.
     */
    public function addItem(
        Item|string|array $item,
        int|float|string|null $price = null,
        int|float|string $quantity = 1,
        int|string|null $id = null,
        ?string $imageUrl = null,
        ?string $description = null,
    ): static {
        $this->items[] = match (true) {
            $item instanceof Item => $item,
            is_array($item) => Item::fromArray($item),
            default => new Item($item, $price ?? throw InvalidNumber::for('price', null), $quantity, $id, $imageUrl, $description),
        };

        return $this;
    }

    /**
     * Add several lines at once.
     *
     * @param  iterable<Item|array<array-key, mixed>>  $items  items or their array form.
     */
    public function addItems(iterable $items): static
    {
        foreach ($items as $item) {
            $this->addItem($item);
        }

        return $this;
    }

    /** Remove the last line, if any. */
    public function popItem(): static
    {
        array_pop($this->items);

        return $this;
    }

    /**
     * Total of one line: `price * quantity`, rounded half-up. This is the only
     * rounding step of a line and the value the subtotal sums.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function lineTotal(Item $item): string
    {
        return Money::round(Money::multiply($item->price, $item->quantity), $this->decimals);
    }

    /**
     * Sum of the line totals.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function subtotal(): string
    {
        return array_reduce(
            $this->items,
            fn (string $sum, Item $item): string => Money::add($sum, $this->lineTotal($item), $this->decimals),
            Money::round('0', $this->decimals),
        );
    }

    /**
     * Amount of one tax rate: a percentage of the subtotal or the fixed amount,
     * rounded half-up on its own.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function tax(TaxRate $rate): string
    {
        return Money::round(
            $rate->type === TaxType::Percentage ? Money::percentage($this->subtotal(), $rate->rate) : $rate->rate,
            $this->decimals,
        );
    }

    /**
     * Sum of every tax rate, each already rounded.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function taxTotal(): string
    {
        return array_reduce(
            $this->taxRates,
            fn (string $sum, TaxRate $rate): string => Money::add($sum, $this->tax($rate), $this->decimals),
            Money::round('0', $this->decimals),
        );
    }

    /**
     * Subtotal plus tax total.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function total(): string
    {
        return Money::add($this->subtotal(), $this->taxTotal(), $this->decimals);
    }

    /**
     * Format an amount for display: rounded half-up to [$decimals], `,` as
     * thousands separator and `.` as decimal point, without going through a
     * float.
     *
     * Example:
     *
     *     Invoice::make()->format('1234567.891'); // "1,234,567.89"
     *
     * @throws InvalidNumber when the amount is not a plain number.
     */
    public function format(int|float|string $amount): string
    {
        return Money::format(Money::parse($amount, 'amount'), $this->decimals);
    }

    /** [subtotal()], formatted with [format()]. */
    public function formattedSubtotal(): string
    {
        return $this->format($this->subtotal());
    }

    /** [taxTotal()], formatted with [format()]. */
    public function formattedTaxTotal(): string
    {
        return $this->format($this->taxTotal());
    }

    /** [total()], formatted with [format()]. */
    public function formattedTotal(): string
    {
        return $this->format($this->total());
    }

    /**
     * Format a date with the `date_format` config, an `isoFormat` string.
     */
    public function formatDate(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->isoFormat(config()->string('invoices.date_format'));
    }

    /**
     * Resolve an image reference to something dompdf can load without an HTTP
     * round trip to the application itself.
     *
     * Absolute http(s) and data URLs and existing local files are returned
     * unchanged; a relative path is resolved against `public_path()`, never
     * outside of it; anything else falls back to `url($path)`.
     */
    public function resolveImageUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $url) || str_starts_with($url, 'data:') || is_file($url)) {
            return $url;
        }

        $public = realpath(public_path());
        $local = realpath(public_path(ltrim(parse_url($url, PHP_URL_PATH) ?: $url, '/')));

        if ($public !== false && $local !== false && is_file($local) && str_starts_with($local, $public.DIRECTORY_SEPARATOR)) {
            return $local;
        }

        return url($url);
    }

    /** Whether at least one item has an image, i.e. the image column is shown. */
    public function shouldDisplayImageColumn(): bool
    {
        return array_any($this->items, fn (Item $item): bool => $item->imageUrl !== null && $item->imageUrl !== '');
    }

    /** Whether at least one item has an id, i.e. the ID column is shown. */
    public function shouldDisplayIdColumn(): bool
    {
        return array_any($this->items, fn (Item $item): bool => $item->id !== null);
    }

    /**
     * Render the PDF and return its bytes.
     *
     * Example:
     *
     *     Mail::raw('Attached', fn ($m) => $m->attachData($invoice->output(), 'invoice.pdf'));
     */
    public function output(): string
    {
        return $this->pdfRenderer()->output($this);
    }

    /**
     * Save the PDF to a filesystem disk.
     *
     * Example:
     *
     *     $invoice->save('invoices/2026-001.pdf', 's3');
     *
     * @param  string  $path  file path inside the disk.
     * @param  string|null  $disk  disk name; null uses the default disk.
     * @return bool whether the disk accepted the write.
     */
    public function save(string $path = 'invoice.pdf', ?string $disk = null): bool
    {
        return (bool) Storage::disk($disk)->put($path, $this->output());
    }

    /**
     * Send the PDF to the browser as a download and write it straight to the
     * output, so nothing may be echoed before it and it ends the request.
     */
    public function download(string $name = 'invoice'): void
    {
        $this->pdfRenderer()->render($this)->stream($name);
    }

    /** Stream the PDF inline, to show it in the browser. Same output rules as [download()]. */
    public function show(string $name = 'invoice'): void
    {
        $this->pdfRenderer()->render($this)->stream($name, ['Attachment' => false]);
    }

    private function pdfRenderer(): PdfRenderer
    {
        return $this->renderer ??= app(PdfRenderer::class);
    }
}
