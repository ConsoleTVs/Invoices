<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use Carbon\CarbonImmutable;
use ConsoleTVs\Invoices\Enums\Direction;
use ConsoleTVs\Invoices\Enums\DocumentType;
use ConsoleTVs\Invoices\Enums\Orientation;
use ConsoleTVs\Invoices\Enums\Paper;
use ConsoleTVs\Invoices\Enums\Stamp;
use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\InvalidDecimals;
use ConsoleTVs\Invoices\Exceptions\InvalidFont;
use ConsoleTVs\Invoices\Exceptions\InvalidNumber;
use ConsoleTVs\Invoices\Support\Currencies;
use ConsoleTVs\Invoices\Support\Money;
use DateTimeInterface;
use Illuminate\Contracts\Mail\Attachable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Support\Traits\Macroable;
use Illuminate\Support\Traits\Tappable;
use Symfony\Component\HttpFoundation\HeaderUtils;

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
 * [$decimals] at fixed points: each line total, each discount, each fee, each
 * tax. Every total is a sum of rounded values, so the numbers on the PDF always
 * add up. See [Support\Money].
 *
 * The total is calculated in this order, see [total()]:
 *
 * 1. subtotal: the sum of the line totals;
 * 2. minus the discounts (each calculated on the subtotal);
 * 3. plus the taxable fees: the result is the tax base;
 * 4. plus the taxes (percentages of the tax base, or fixed amounts);
 * 5. plus the fees that are not taxable: the total.
 *
 * The invoice is also a Laravel citizen: it is [Responsable] (return it from a
 * controller to show the PDF inline), [Htmlable] (`toHtml()` renders the Blade
 * template, handy for previews and tests) and [Attachable] (`->attach($invoice)`
 * in Mailables and mail notifications).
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
 *     return $invoice;         // from a controller: the PDF, inline
 *
 * @phpstan-consistent-constructor
 */
class Invoice implements Attachable, Htmlable, Responsable
{
    use Conditionable;
    use Localizable {
        withLocale as private;
    }
    use Macroable;
    use Tappable;

    /**
     * Languages written right to left. When the invoice has no explicit
     * [$direction], the language part of the locale (`ar` of `ar_SA`) is looked up here.
     */
    private const array RTL_LANGUAGES = ['ar', 'fa', 'he', 'ur'];

    /**
     * Heading printed on the document, e.g. `Credit note`. Null (the default)
     * prints the translated name of the [$type]; use [heading()] to read the final text.
     */
    public protected(set) ?string $name;

    /** What kind of document this is; changes the default heading and the due date label. */
    public protected(set) DocumentType $type = DocumentType::Invoice;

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

    /**
     * Locale of labels, dates and numbers while rendering. Null follows the
     * application locale at the moment of rendering; see [resolvedLocale()].
     */
    public protected(set) ?string $locale = null;

    /** Text direction; null derives it from the locale, see [resolvedDirection()]. */
    public protected(set) ?Direction $direction = null;

    /** CSS font family of the document, see [font()]. */
    public protected(set) string $font;

    /**
     * Status watermark: a [Stamp] (translated) or free text (printed as is); null prints none.
     */
    public protected(set) Stamp|string|null $stamp = null;

    /** File name used by [download()], [show()] and mail attachments; null derives it, see [pdfFilename()]. */
    public protected(set) ?string $filename = null;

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

    /**
     * Reductions of the subtotal, in print order.
     *
     * @var list<Discount>
     */
    public protected(set) array $discounts = [];

    /**
     * Fixed charges such as delivery, in print order.
     *
     * @var list<Fee>
     */
    public protected(set) array $fees = [];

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
     * @throws InvalidFont when the configured font is not a plain family name.
     */
    public function __construct(?string $name = null, protected ?PdfRenderer $renderer = null)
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
            ->font($config->string('invoices.font'))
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
     *
     * @param  string|null  $name  the heading; null prints the translated name of the document type.
     */
    public static function make(?string $name = null): static
    {
        return new static($name);
    }

    /**
     * Start a quote: "Quote" as heading and "Valid until" instead of "Due date".
     *
     * Example:
     *
     *     Invoice::quote()->addItem('Website', 1200)->dueDate(now()->addDays(30));
     */
    public static function quote(?string $name = null): static
    {
        return static::make($name)->type(DocumentType::Quote);
    }

    /** Start a receipt, the proof of a payment already made: the date reads "Payment date" and no due date is printed. See [quote()]. */
    public static function receipt(?string $name = null): static
    {
        return static::make($name)->type(DocumentType::Receipt);
    }

    /** Start a credit note, a document that reduces what a customer owes. Add refunded lines as usual. See [quote()]. */
    public static function creditNote(?string $name = null): static
    {
        return static::make($name)->type(DocumentType::CreditNote);
    }

    /** Start a proforma invoice, a preliminary invoice that is not a request for payment yet. See [quote()]. */
    public static function proforma(?string $name = null): static
    {
        return static::make($name)->type(DocumentType::Proforma);
    }

    /**
     * Set the heading printed on the document; null goes back to the translated
     * name of the [$type].
     */
    public function name(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Set the kind of document. It changes the default heading and the label of
     * the due date, nothing else.
     *
     * Example:
     *
     *     $invoice->type(DocumentType::CreditNote);
     */
    public function type(DocumentType $type): static
    {
        $this->type = $type;

        return $this;
    }

    /**
     * The heading to print: the explicit [$name], else the type's label in the
     * current application locale. The renderer calls it while the invoice [$locale]
     * is applied; outside of rendering the result follows the application locale.
     */
    public function heading(): string
    {
        return $this->name ?? $this->type->label();
    }

    /**
     * Set the locale used for labels, dates and numbers while the document is
     * rendered (`es`, `pt_BR`, `fr-CH`). The application locale is restored
     * afterwards. Null follows the application locale again.
     *
     * Example:
     *
     *     $invoice->locale('es');
     */
    public function locale(?string $locale): static
    {
        $this->locale = $locale === '' ? null : $locale;

        return $this;
    }

    /** The locale rendering uses: the invoice's own, else the application locale right now. */
    public function resolvedLocale(): string
    {
        return $this->locale ?? app()->getLocale();
    }

    /**
     * Force the text direction. `rtl` sets `dir="rtl"` and mirrors the layout.
     * Null derives it from the locale again: Arabic, Persian, Hebrew and Urdu
     * are right to left.
     *
     * dompdf does not shape Arabic script, see the README before using it.
     *
     * @throws Exceptions\InvalidDirection when the string is not `ltr` or `rtl`.
     */
    public function direction(Direction|string|null $direction): static
    {
        $this->direction = $direction === null ? null : Direction::fromInput($direction);

        return $this;
    }

    /** The direction rendering uses: the explicit one, else from the language of [resolvedLocale()]. */
    public function resolvedDirection(): Direction
    {
        $language = strtolower(preg_split('/[-_]/', $this->resolvedLocale())[0] ?? '');

        return $this->direction ?? (in_array($language, self::RTL_LANGUAGES, true) ? Direction::Rtl : Direction::Ltr);
    }

    /**
     * Set the CSS font family of the whole document.
     *
     * The default, `Helvetica`, is one of the PDF core fonts: nothing is
     * embedded, so files stay small, but it only covers Latin (Western European)
     * text. Use `DejaVu Sans`, which dompdf bundles, for Cyrillic, Greek and
     * other scripts. Fonts installed in dompdf's font directory can be used by
     * their registered name.
     *
     * @throws InvalidFont when the name has other characters than letters, digits, spaces, `-` and `_`.
     */
    public function font(string $font): static
    {
        $font = trim($font);

        if (preg_match('/^[\p{L}\p{N} _-]+$/u', $font) !== 1) {
            throw InvalidFont::for($font);
        }

        $this->font = $font;

        return $this;
    }

    /**
     * Print a status watermark, rotated and semi-transparent, on every page.
     *
     * Example:
     *
     *     $invoice->stamp('OVERDUE');
     *     $invoice->stamp(Stamp::Paid);
     *     $invoice->stamp(null);
     *
     * @param  Stamp|string|null  $stamp  a translated [Stamp], free text, or null/`''` for none.
     */
    public function stamp(Stamp|string|null $stamp): static
    {
        $this->stamp = $stamp === '' ? null : $stamp;

        return $this;
    }

    /** Stamp the document as paid, translated. */
    public function paid(): static
    {
        return $this->stamp(Stamp::Paid);
    }

    /** Stamp the document as void, translated. */
    public function void(): static
    {
        return $this->stamp(Stamp::Void);
    }

    /** The watermark text in the current locale, or null when there is no stamp. */
    public function stampText(): ?string
    {
        return $this->stamp instanceof Stamp ? $this->stamp->label() : $this->stamp;
    }

    /**
     * Set the file name used when the PDF is downloaded, shown or attached to a
     * mail. `.pdf` is appended when missing. Null derives it from the heading
     * and the number, see [pdfFilename()].
     *
     * Example:
     *
     *     $invoice->filename('invoice-2026-001');
     */
    public function filename(?string $filename): static
    {
        $this->filename = $filename === '' ? null : $filename;

        return $this;
    }

    /**
     * The final file name, always ending in `.pdf`.
     *
     * Precedence: `$filename`, the one set with [filename()], then a slug of the
     * heading and the number in the invoice locale (`invoice-4021.pdf`,
     * `factura-4021.pdf` for Spanish, `invoice.pdf` when the heading has no
     * Latin letters).
     *
     * @param  string|null  $filename  an override for this call only.
     */
    public function pdfFilename(?string $filename = null): string
    {
        $name = $filename ?? $this->filename ?? $this->withLocale(
            $this->locale,
            fn (): string => Str::slug($this->heading().' '.$this->number) ?: 'invoice',
        );

        return str_ends_with(strtolower($name), '.pdf') ? $name : $name.'.pdf';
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
     * Add a discount, subtracted from the subtotal before the taxes.
     *
     * Several discounts are each calculated on the subtotal and added up, they
     * do not compound. Discounts are not capped: they may exceed the subtotal.
     *
     * Example:
     *
     *     $invoice->discount('Early payment', 10);                    // 10% of the subtotal
     *     $invoice->discount('Voucher', 5, TaxType::Fixed);           // 5.00
     *     $invoice->discount(Discount::percentage('Loyalty', 2.5));
     *
     * @param  Discount|string  $name  a ready made discount, or the name of a new one.
     * @param  int|float|string  $value  percentage or fixed amount, not negative; ignored when `$name` is a [Discount].
     * @param  TaxType|string  $type  `percentage` or `fixed`; ignored when `$name` is a [Discount].
     *
     * @throws InvalidNumber when the value is not a plain number.
     * @throws Exceptions\InvalidAdjustment when the value is negative.
     * @throws Exceptions\UnknownTaxType when the type is not valid.
     */
    public function discount(Discount|string $name, int|float|string $value = 0, TaxType|string $type = TaxType::Percentage): static
    {
        $this->discounts[] = $name instanceof Discount ? $name : new Discount($name, $value, $type);

        return $this;
    }

    /**
     * Add a fixed charge such as delivery or handling.
     *
     * A taxable fee is added to the tax base, so the percentage taxes apply to
     * it; a fee that is not taxable is added after the taxes.
     *
     * Example:
     *
     *     $invoice->fee('Delivery', 4.90);
     *     $invoice->fee('Deposit', 20, taxable: false);
     *
     * @param  Fee|string  $name  a ready made fee, or the name of a new one.
     * @param  int|float|string  $amount  not negative; ignored when `$name` is a [Fee].
     * @param  bool  $taxable  ignored when `$name` is a [Fee].
     *
     * @throws InvalidNumber when the amount is not a plain number.
     * @throws Exceptions\InvalidAdjustment when the amount is negative.
     */
    public function fee(Fee|string $name, int|float|string $amount = 0, bool $taxable = true): static
    {
        $this->fees[] = $name instanceof Fee ? $name : new Fee($name, $amount, $taxable);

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
     * Amount of one discount: a percentage of the subtotal or the fixed amount,
     * rounded half-up on its own. Positive; it is subtracted by [taxBase()].
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function discountAmount(Discount $discount): string
    {
        return Money::round(
            $discount->type === TaxType::Percentage ? Money::percentage($this->subtotal(), $discount->value) : $discount->value,
            $this->decimals,
        );
    }

    /**
     * Sum of every discount, each already rounded.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function discountTotal(): string
    {
        return array_reduce(
            $this->discounts,
            fn (string $sum, Discount $discount): string => Money::add($sum, $this->discountAmount($discount), $this->decimals),
            Money::round('0', $this->decimals),
        );
    }

    /**
     * Amount of one fee, rounded half-up to [$decimals].
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function feeAmount(Fee $fee): string
    {
        return Money::round($fee->amount, $this->decimals);
    }

    /**
     * Sum of every fee, taxable or not, each already rounded.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function feeTotal(): string
    {
        return $this->sumFees($this->fees);
    }

    /**
     * What the percentage taxes are calculated on: the subtotal, minus the
     * discounts, plus the taxable fees.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function taxBase(): string
    {
        return Money::add(
            Money::subtract($this->subtotal(), $this->discountTotal(), $this->decimals),
            $this->sumFees(array_filter($this->fees, fn (Fee $fee): bool => $fee->taxable)),
            $this->decimals,
        );
    }

    /**
     * Amount of one tax rate: a percentage of the [taxBase()] or the fixed
     * amount, rounded half-up on its own.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function tax(TaxRate $rate): string
    {
        return Money::round(
            $rate->type === TaxType::Percentage ? Money::percentage($this->taxBase(), $rate->rate) : $rate->rate,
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
     * The amount due: [taxBase()] plus [taxTotal()] plus the fees that are not
     * taxable. Every operand is already rounded, so the printed lines add up
     * to this value exactly.
     *
     * @return numeric-string exactly [$decimals] decimals.
     */
    public function total(): string
    {
        return Money::add(
            Money::add($this->taxBase(), $this->taxTotal(), $this->decimals),
            $this->sumFees(array_filter($this->fees, fn (Fee $fee): bool => !$fee->taxable)),
            $this->decimals,
        );
    }

    /**
     * @param  array<array-key, Fee>  $fees
     * @return numeric-string exactly [$decimals] decimals.
     */
    private function sumFees(array $fees): string
    {
        return array_reduce(
            $fees,
            fn (string $sum, Fee $fee): string => Money::add($sum, $this->feeAmount($fee), $this->decimals),
            Money::round('0', $this->decimals),
        );
    }

    /**
     * Format an amount as a plain number: rounded half-up to [$decimals], `,`
     * as thousands separator and `.` as decimal point, without going through a
     * float and whatever the locale. [money()] is what the template prints.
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
     * Format an amount with its currency, for display.
     *
     * With `ext-intl` the amount is formatted by `Number::currency()` in the
     * [resolvedLocale()] (`1.234,50 €` in Spanish, `€1,234.50` in English), with
     * the invoice [$decimals]. Without it the amount is printed by [format()]
     * followed by the currency symbol (`1,234.50 €`) whatever the locale.
     *
     * `Number::currency()` only takes floats. The amount is rounded as a decimal
     * string first, and when it has more than 15 significant digits, which a
     * float cannot hold exactly, the exact [format()] output is used instead of
     * silently dropping digits. Such amounts therefore always print in the
     * English style, as do all amounts when ICU does not know the locale.
     *
     * Example:
     *
     *     Invoice::make()->locale('en')->money('1234.5'); // "€1,234.50"
     *
     * @throws InvalidNumber when the amount is not a plain number.
     */
    public function money(int|float|string $amount): string
    {
        $value = Money::round(Money::parse($amount, 'amount'), $this->decimals);

        if ($this->hasIntl() && Money::fitsFloat($value)) {
            try {
                return (string) Number::currency((float) $value, $this->currency, $this->resolvedLocale(), $this->decimals);
            } catch (\ValueError) {
                // A locale ICU does not know (`xx`): print with the plain formatter instead of failing the document.
            }
        }

        return Money::format($value, $this->decimals).' '.$this->currencySymbol;
    }

    /**
     * Whether locale aware money formatting is available. A seam for tests and
     * subclasses; the answer is `extension_loaded('intl')`.
     */
    protected function hasIntl(): bool
    {
        return extension_loaded('intl');
    }

    /**
     * Format a date with the `date_format` config, an `isoFormat` string, in
     * the [resolvedLocale()] (`miércoles 4 de marzo de 2026` for `es`).
     */
    public function formatDate(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->settings(['locale' => $this->resolvedLocale()])->isoFormat(config()->string('invoices.date_format'));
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
     * Render the Blade template to HTML, in the invoice locale, without
     * building the PDF. Useful to preview the document in a browser and to
     * assert on its content in tests.
     *
     * Example:
     *
     *     Route::get('/preview', fn () => Invoice::make()->addItem('Widget', 10)->toHtml());
     */
    #[\Override]
    public function toHtml(): string
    {
        return $this->pdfRenderer()->html($this);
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
     * Build a response that makes the browser download the PDF.
     *
     * The response is a plain `Illuminate\Http\Response`, so middleware and
     * `->header()` keep working. It carries `Content-Type: application/pdf`,
     * `Content-Length` and an `attachment` `Content-Disposition` that is safe
     * for non-ASCII names.
     *
     * Example:
     *
     *     return $invoice->download();                  // invoice-4021.pdf
     *     return $invoice->download('Q3 report');       // Q3 report.pdf
     *
     * @param  string|null  $filename  overrides [filename()] and the derived name; `.pdf` is appended when missing.
     */
    public function download(?string $filename = null): Response
    {
        return $this->pdfResponse('attachment', $filename);
    }

    /**
     * Build a response that shows the PDF inline in the browser. Same as
     * [download()] but with an `inline` `Content-Disposition`; this is also
     * what returning the invoice from a controller does.
     *
     * Example:
     *
     *     return $invoice->show();
     */
    public function show(?string $filename = null): Response
    {
        return $this->pdfResponse('inline', $filename);
    }

    /** Alias of [show()]. */
    public function stream(?string $filename = null): Response
    {
        return $this->show($filename);
    }

    /**
     * Turn the invoice into an inline PDF response, so a controller or a route
     * can return it directly.
     *
     * Example:
     *
     *     Route::get('/invoices/{id}', fn (int $id) => Invoice::make()->number($id)->addItem('Widget', 10));
     *
     * @param  \Illuminate\Http\Request  $request
     */
    #[\Override]
    public function toResponse($request): Response
    {
        return $this->show();
    }

    /**
     * Describe the PDF as a mail attachment, so `->attach($invoice)` works in
     * Mailables (`attachments()`) and mail notifications. The PDF is rendered
     * only when the message is built. Needs `illuminate/mail`.
     *
     * Example:
     *
     *     public function attachments(): array
     *     {
     *         return [$this->invoice];
     *     }
     */
    #[\Override]
    public function toMailAttachment(): Attachment
    {
        return Attachment::fromData(fn (): string => $this->output(), $this->pdfFilename())->withMime('application/pdf');
    }

    /**
     * Render the PDF into a response.
     *
     * The file name goes into `filename*` (RFC 6266) as is, plus a transliterated
     * ASCII only copy for old clients. `/`, `\`, `%`, quotes and control
     * characters never reach the header.
     *
     * @param  'attachment'|'inline'  $disposition
     */
    private function pdfResponse(string $disposition, ?string $filename): Response
    {
        $name = str_replace(['/', '\\'], '-', $this->pdfFilename($filename));
        $fallback = preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '-', Str::ascii($name)) ?? 'invoice.pdf';
        $pdf = $this->output();

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($pdf),
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $name, $fallback),
        ]);
    }

    private function pdfRenderer(): PdfRenderer
    {
        return $this->renderer ??= app(PdfRenderer::class);
    }
}
