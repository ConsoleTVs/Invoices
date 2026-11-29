<?php

declare(strict_types=1);

// Covers rendering the default template to HTML and to a real PDF, plus output(), save() and streaming.

use Carbon\Carbon;
use ConsoleTVs\Invoices\Invoice;
use ConsoleTVs\Invoices\PdfRenderer;
use Illuminate\Support\Facades\Storage;

/** Render an invoice to a laid out dompdf document through the container's renderer. */
function pdf(Invoice $invoice): Dompdf\Dompdf
{
    return app(PdfRenderer::class)->render($invoice);
}

/** Build an invoice with enough items to need several pages. */
function longInvoice(bool $pagination): Invoice
{
    $invoice = Invoice::make()->withPagination($pagination);
    foreach (range(1, 120) as $i) {
        $invoice->addItem("Item $i", 1.5, 2, $i);
    }

    return $invoice;
}

it('renders dates, items and totals in the default template', function () {
    $html = html(
        Invoice::make()->taxRate('VAT', 21)
            ->date(Carbon::parse('2026-03-04'))
            ->dueDate(Carbon::parse('2026-04-05'))
            ->number(77)
            ->customer(['name' => 'Jane Roe', 'id' => 'X1', 'email' => 'jane@example.com'])
            ->addItem('Widget', 10.25, 2, 'W-1', description: 'Blue one')
            ->addItem('Gadget', 3, 1, 'G-1')
    );

    expect($html)
        ->toContain('Wednesday 4 March 2026')
        ->toContain('Sunday 5 April 2026')
        ->toContain('Invoice #: </b> 77')
        ->toContain('Widget')->toContain('W-1')->toContain('Blue one')
        ->toContain('10.25 €')->toContain('20.50 €')
        ->toContain('23.50 €')       // subtotal
        ->toContain('VAT (21%)')->toContain('4.94 €')
        ->toContain('28.44 €')       // total
        ->toContain('Jane Roe')->toContain('ID: X1')->toContain('jane@example.com')
        ->not->toContain('<img');
});

it('does not render a tax row without tax rates', function () {
    $html = html(Invoice::make()->addItem('A', 1));

    expect($html)->toContain('Subtotal')->toContain('TOTAL')
        ->and(substr_count($html, '<tr>'))->toBe(1 + 1 + 2); // items head, one item, subtotal, total
});

it('hides empty details, the id label and the id column', function () {
    $html = html(
        Invoice::make()->business(['name' => 'Acme'])->customer(['name' => 'Jane'])->addItem('Widget', 1)
    );

    expect($html)->not->toContain('ID:')->not->toContain('<th>ID</th>')
        ->and(substr_count($html, '<br />'))->toBeLessThan(12);
});

it('shows a placeholder for missing parties', function () {
    $html = html(Invoice::make()->business([])->addItem('A', 1));

    expect($html)->toContain('No business details')->toContain('No customer details');
});

it('omits the due date and honors the date_format config', function () {
    config(['invoices.date_format' => 'YYYY-MM-DD']);
    $html = html(Invoice::make()->dueDate(null)->date(Carbon::parse('2026-03-04'))->addItem('A', 1));

    expect($html)->toContain('2026-03-04')->not->toContain('Due date');
});

it('renders the logo only when set', function () {
    expect(html(Invoice::make()->logo('https://example.com/logo.png')->addItem('A', 1)))
        ->toContain('src="https://example.com/logo.png"');
});

it('renders a real PDF', function () {
    $output = Invoice::make()->paper('a4')->addItem('Widget', 10, 2)->number(1)->output();

    expect($output)->not->toBeEmpty()->toStartWith('%PDF');
});

it('draws page numbers only when paginated and enabled', function () {
    $with = pdf(longInvoice(true));
    $without = pdf(longInvoice(false));

    expect($with->getCanvas()->get_page_count())->toBeGreaterThan(1)
        ->and(strlen($with->output() ?? ''))->toBeGreaterThan(strlen($without->output() ?? ''));
});

it('does not paginate a single page invoice', function () {
    $paginated = pdf(Invoice::make()->withPagination(true)->addItem('A', 1));
    $plain = pdf(Invoice::make()->withPagination(false)->addItem('A', 1));

    expect($paginated->getCanvas()->get_page_count())->toBe(1)
        ->and(abs(strlen($paginated->output() ?? '') - strlen($plain->output() ?? '')))->toBeLessThan(50);
});

it('keeps pagination settings per invoice within one request', function () {
    $sizes = array_map(
        fn (bool $pagination): int => strlen(longInvoice($pagination)->output()),
        [true, false, true]
    );

    expect($sizes[0])->toBeGreaterThan($sizes[1])
        ->and($sizes[2])->toBeGreaterThan($sizes[1]);
});

it('renders a local image and a data URI image', function () {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    $output = Invoice::make()->logo($png)->addItem('A', 1, 1, null, $png)->output();

    expect($output)->toStartWith('%PDF');
});

it('renders a logo stored under public_path through the chroot', function () {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    file_put_contents(public_path('logo-test.png'), $png);

    $withLogo = Invoice::make()->logo('logo-test.png')->addItem('A', 1)->output();
    $without = Invoice::make()->addItem('A', 1)->output();
    unlink(public_path('logo-test.png'));

    expect($withLogo)->toStartWith('%PDF')->and(strlen($withLogo))->toBeGreaterThan(strlen($without));
});

it('configures dompdf securely from the config', function () {
    config([
        'invoices.pdf.remote_enabled' => false,
        'invoices.pdf.allowed_remote_hosts' => ['cdn.example.com'],
        'invoices.pdf.chroot' => base_path(),
    ]);

    $options = pdf(Invoice::make()->addItem('A', 1))->getOptions();

    expect($options->getIsPhpEnabled())->toBeFalse()
        ->and($options->getIsRemoteEnabled())->toBeFalse()
        ->and($options->getAllowedRemoteHosts())->toBe(['cdn.example.com'])
        ->and($options->getChroot())->toBe([realpath(base_path())]);
});

it('defaults the chroot to the public and storage paths and keeps PHP off', function () {
    $options = pdf(Invoice::make()->addItem('A', 1))->getOptions();

    expect($options->getIsPhpEnabled())->toBeFalse()
        ->and($options->getIsRemoteEnabled())->toBeTrue()
        ->and($options->getChroot())->toBe([realpath(public_path()), realpath(storage_path('app'))]);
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
