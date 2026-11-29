<?php

declare(strict_types=1);

// Covers document types, status stamps and a PDF smoke test per type.

use Carbon\Carbon;
use ConsoleTVs\Invoices\Enums\DocumentType;
use ConsoleTVs\Invoices\Enums\Stamp;
use ConsoleTVs\Invoices\Invoice;

it('defaults to an invoice', function () {
    $invoice = Invoice::make();

    expect($invoice->type)->toBe(DocumentType::Invoice)->and($invoice->name)->toBeNull()->and($invoice->heading())->toBe('Invoice');
});

it('creates every document type with its heading', function (Invoice $invoice, DocumentType $type, string $heading) {
    expect($invoice->type)->toBe($type)
        ->and($invoice->heading())->toBe($heading)
        ->and($invoice->addItem('A', 1)->toHtml())->toContain("<h2>$heading ");
})->with([
    'invoice' => [fn () => Invoice::make(), DocumentType::Invoice, 'Invoice'],
    'quote' => [fn () => Invoice::quote(), DocumentType::Quote, 'Quote'],
    'receipt' => [fn () => Invoice::receipt(), DocumentType::Receipt, 'Receipt'],
    'credit note' => [fn () => Invoice::creditNote(), DocumentType::CreditNote, 'Credit note'],
    'proforma' => [fn () => Invoice::proforma(), DocumentType::Proforma, 'Proforma invoice'],
    'type setter' => [fn () => Invoice::make()->type(DocumentType::Quote), DocumentType::Quote, 'Quote'],
]);

it('lets an explicit name win over the type', function () {
    $quote = Invoice::quote('Offer 12');

    expect($quote->heading())->toBe('Offer 12')->and($quote->toHtml())->toContain('<h2>Offer 12')
        ->and($quote->name(null)->heading())->toBe('Quote');
});

it('labels the due date "Valid until" on quotes only', function () {
    $due = Carbon::parse('2026-04-05');

    expect(Invoice::quote()->dueDate($due)->toHtml())->toContain('<b>Valid until:</b>')->not->toContain('Due date')
        ->and(Invoice::make()->dueDate($due)->toHtml())->toContain('<b>Due date:</b>')->not->toContain('Valid until')
        ->and(Invoice::creditNote()->dueDate($due)->toHtml())->toContain('Due date')
        ->and(Invoice::quote()->dueDate(null)->toHtml())->not->toContain('Valid until');
});

it('prints a payment date and no due date on receipts', function () {
    $html = Invoice::receipt()->dueDate(Carbon::parse('2026-04-05'))->date(Carbon::parse('2026-03-04'))->toHtml();

    expect($html)->toContain('<b>Payment date:</b> Wednesday 4 March 2026')->not->toContain('Due date')->not->toContain('Sunday 5 April')
        ->and(Invoice::receipt()->locale('es')->toHtml())->toContain('Fecha de pago')
        ->and(Invoice::make()->toHtml())->not->toContain('Payment date');
});

it('translates headings and the quote date label', function () {
    $quote = Invoice::quote()->locale('es')->dueDate(Carbon::parse('2026-04-05'))->toHtml();

    expect($quote)->toContain('<h2>Presupuesto')->toContain('Válido hasta')
        ->and(Invoice::creditNote()->locale('fr')->toHtml())->toContain('<h2>Avoir')
        ->and(Invoice::receipt()->locale('de')->toHtml())->toContain('<h2>Quittung')
        ->and(Invoice::proforma()->locale('it')->toHtml())->toContain('<h2>Fattura proforma');
});

it('keeps the calculations identical for every type', function () {
    foreach (DocumentType::cases() as $type) {
        expect(Invoice::make()->type($type)->addItem('A', '10.25', 2)->taxRate('VAT', 21)->total())->toBe('24.81');
    }
});

it('prints no stamp by default', function () {
    expect(Invoice::make()->addItem('A', 1)->toHtml())->not->toContain('class="stamp"');
});

it('prints a rotated semi-transparent stamp', function () {
    $html = Invoice::make()->addItem('A', 1)->stamp('OVERDUE')->toHtml();

    expect($html)->toContain('<div class="stamp">OVERDUE</div>')
        ->toContain('transform: rotate(-30deg)')->toContain('opacity: .18')->toContain('position: fixed');
});

it('stamps as paid or void in the invoice locale', function () {
    expect(Invoice::make()->paid()->stamp)->toBe(Stamp::Paid)
        ->and(Invoice::make()->void()->stamp)->toBe(Stamp::Void)
        ->and(Invoice::make()->paid()->stampText())->toBe('PAID')
        ->and(Invoice::make()->locale('es')->paid()->toHtml())->toContain('>PAGADA<')
        ->and(Invoice::make()->locale('fr')->void()->toHtml())->toContain('>ANNULÉE<')
        ->and(Invoice::make()->locale('ca')->paid()->toHtml())->toContain('>PAGADA<')
        ->and(Invoice::make()->stamp(Stamp::Void)->stamp(null)->toHtml())->not->toContain('class="stamp"')
        ->and(Invoice::make()->stamp('')->stamp)->toBeNull();
});

it('escapes the stamp and shrinks long ones to fit the page', function () {
    $html = Invoice::make()->stamp('<b>X</b>')->toHtml();
    $short = Invoice::make()->stamp('PAID')->toHtml();
    $long = Invoice::make()->stamp(str_repeat('LONG', 8))->toHtml();

    expect($html)->not->toContain('<b>X</b>')->toContain('&lt;b&gt;X&lt;/b&gt;')
        ->and($short)->toContain('font-size: 110px')
        ->and($long)->toContain('font-size: 27px');
});

it('renders a real PDF for every document type', function (DocumentType $type) {
    $pdf = Invoice::make()->type($type)->paper('a4')->number(1)->customer(['name' => 'Jane'])
        ->addItem('Widget', 10, 2)->discount('Promo', 10)->fee('Delivery', 3)->taxRate('VAT', 21)
        ->dueDate(Carbon::parse('2026-04-05'))->stamp('PAID')->output();

    expect($pdf)->toStartWith('%PDF')->and(strlen($pdf))->toBeGreaterThan(1000);
})->with(DocumentType::cases());

it('renders a stamped PDF on every page of a long document', function () {
    $stamped = longInvoice(false)->stamp('PAID');
    $plain = longInvoice(false);

    expect(pdf($stamped)->getCanvas()->get_page_count())->toBeGreaterThan(1)
        ->and(strlen($stamped->output()))->toBeGreaterThan(strlen($plain->output()));
});

it('keeps the repeated header and pagination working with the new template', function () {
    $invoice = longInvoice(true)->duplicateHeader()->locale('es');

    expect($invoice->toHtml())->toContain('@page { margin-top: 140px;}')
        ->and(pdf($invoice)->getCanvas()->get_page_count())->toBeGreaterThan(1)
        ->and($invoice->output())->toStartWith('%PDF');
});

it('hides sections that have no content', function () {
    $html = Invoice::make()->business([])->customer([])->logo(null)->dueDate(null)->addItem('A', 1)->toHtml();

    expect($html)->not->toContain('Notes')->not->toContain('class="well"')->not->toContain('<img')
        ->not->toContain('Due date')->not->toContain('Number')->not->toContain('Tax base')->not->toContain('class="stamp"')
        ->not->toContain('<th>ID</th>')->not->toContain('<th>Image</th>');
});
