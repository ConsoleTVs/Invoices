<?php

// Covers rendering the default template to HTML and to a real PDF, plus save().

use Carbon\Carbon;
use ConsoleTVs\Invoices\Classes\Invoice;
use ConsoleTVs\Invoices\Classes\PDF;
use Illuminate\Support\Facades\Storage;

/** Build an invoice with enough items to need several pages. */
function longInvoice(bool $pagination): Invoice
{
    $invoice = Invoice::make()->with_pagination($pagination);
    foreach (range(1, 120) as $i) {
        $invoice->addItem("Item $i", 1.5, 2, $i);
    }

    return $invoice;
}

it('renders dates, items and totals in the default template', function () {
    $html = html(
        Invoice::make()->taxRates([])->taxRate('VAT', 21)
            ->date(Carbon::parse('2026-03-04'))
            ->due_date(Carbon::parse('2026-04-05'))
            ->number(77)
            ->customer(['name' => 'Jane Roe', 'id' => 'X1'])
            ->addItem('Widget', 10.25, 2, 'W-1')
            ->addItem('Gadget', 3, 1, 'G-1')
    );

    expect($html)
        ->toContain('Wednesday 4 March 2026')
        ->toContain('Sunday 5 April 2026')
        ->toContain('Invoice #: </b> 77')
        ->toContain('Widget')->toContain('W-1')
        ->toContain('10.25 €')->toContain('20.50 €')
        ->toContain('23.50 €')       // subtotal
        ->toContain('VAT (21%)')->toContain('4.94 €')
        ->toContain('28.44 €')       // total
        ->toContain('Jane Roe')->toContain('ID: X1')
        ->not->toContain('<img');
});

it('does not render the placeholder tax row', function () {
    $html = html(Invoice::make()->addItem('A', 1));

    expect($html)->toContain('Subtotal')->toContain('TOTAL')
        ->and(substr_count($html, '0.00 €'))->toBe(0)
        ->and(substr_count($html, '<tr>'))->toBe(1 + 1 + 2); // items head, one item, subtotal, total
});

it('hides empty details, the id label and the id column', function () {
    $html = html(
        Invoice::make()->business(['name' => 'Acme'])->customer(['name' => 'Jane'])->addItem('Widget', 1)
    );

    expect($html)->not->toContain('ID:')->not->toContain('<th>ID</th>')
        ->and(substr_count($html, '<br />'))->toBeLessThan(12);
});

it('omits the due date and honors the date_format config', function () {
    config(['invoices.date_format' => 'YYYY-MM-DD']);
    $html = html(Invoice::make()->due_date(null)->date(Carbon::parse('2026-03-04'))->addItem('A', 1));

    expect($html)->toContain('2026-03-04')->not->toContain('Due date');
});

it('renders the logo only when set', function () {
    expect(html(Invoice::make()->logo('https://example.com/logo.png')->addItem('A', 1)))
        ->toContain('src="https://example.com/logo.png"');
});

it('renders a real PDF', function () {
    $output = PDF::generate(Invoice::make()->paper('a4')->addItem('Widget', 10, 2)->number(1))->output();

    expect($output)->not->toBeEmpty()->toStartWith('%PDF');
});

it('draws page numbers only when paginated and enabled', function () {
    $with = PDF::generate(longInvoice(true));
    $without = PDF::generate(longInvoice(false));

    expect($with->getCanvas()->get_page_count())->toBeGreaterThan(1)
        ->and(strlen($with->output()))->toBeGreaterThan(strlen($without->output()));
});

it('does not paginate a single page invoice', function () {
    $paginated = PDF::generate(Invoice::make()->with_pagination(true)->addItem('A', 1));
    $plain = PDF::generate(Invoice::make()->with_pagination(false)->addItem('A', 1));

    expect($paginated->getCanvas()->get_page_count())->toBe(1)
        ->and(abs(strlen($paginated->output()) - strlen($plain->output())))->toBeLessThan(50);
});

it('keeps pagination settings per invoice within one request', function () {
    $sizes = array_map(
        fn ($pagination) => strlen(PDF::generate(longInvoice($pagination))->output()),
        [true, false, true]
    );

    expect($sizes[0])->toBeGreaterThan($sizes[1])
        ->and($sizes[2])->toBeGreaterThan($sizes[1]);
});

it('renders a local image and a data URI image', function () {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    $output = PDF::generate(Invoice::make()->logo($png)->addItem('A', 1, 1, '-', $png))->output();

    expect($output)->toStartWith('%PDF');
});

it('renders a logo stored under public_path through the chroot', function () {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    file_put_contents(public_path('logo-test.png'), $png);

    $withLogo = PDF::generate(Invoice::make()->logo('logo-test.png')->addItem('A', 1))->output();
    $without = PDF::generate(Invoice::make()->addItem('A', 1))->output();
    unlink(public_path('logo-test.png'));

    expect($withLogo)->toStartWith('%PDF')->and(strlen($withLogo))->toBeGreaterThan(strlen($without));
});

it('saves to a fake disk and returns the result', function () {
    Storage::fake('invoices');

    $saved = Invoice::make()->addItem('A', 1)->save('nested/inv.pdf', 'invoices');

    expect($saved)->toBeTrue();
    Storage::disk('invoices')->assertExists('nested/inv.pdf');
    expect(Storage::disk('invoices')->get('nested/inv.pdf'))->toStartWith('%PDF');
});

it('saves to the default disk', function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);

    Invoice::make()->addItem('A', 1)->save();

    Storage::disk('local')->assertExists('invoice.pdf');
});

it('streams the PDF for show and download', function () {
    foreach (['show', 'download'] as $method) {
        ob_start();
        @Invoice::make()->addItem('A', 1)->$method('x');

        expect(ob_get_clean())->toStartWith('%PDF');
    }
});
