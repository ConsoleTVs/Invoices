<?php

declare(strict_types=1);

// Covers the Laravel integration: HTTP responses, Responsable, Htmlable, mail attachments and file names.

use ConsoleTVs\Invoices\Invoice;
use Illuminate\Contracts\Mail\Attachable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

/** A Mailable that attaches the invoice by passing it to attachments(). */
function invoiceMail(Invoice $invoice): Mailable
{
    return new class($invoice) extends Mailable
    {
        public function __construct(public Invoice $invoice) {}

        public function envelope(): Envelope
        {
            return new Envelope(subject: 'Your invoice');
        }

        public function content(): Content
        {
            return new Content(htmlString: '<p>Here it is</p>');
        }

        /** @return list<Invoice> */
        public function attachments(): array
        {
            return [$this->invoice];
        }
    };
}

it('implements the Laravel contracts', function () {
    expect(Invoice::make())->toBeInstanceOf(Responsable::class)
        ->toBeInstanceOf(Htmlable::class)
        ->toBeInstanceOf(Attachable::class);
});

it('downloads with the right headers', function () {
    $invoice = Invoice::make()->number(4021)->addItem('A', 1);
    $response = $invoice->download();

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=invoice-4021.pdf')
        ->and($response->headers->get('Content-Length'))->toBe((string) strlen((string) $response->getContent()))
        ->and($response->getContent())->toStartWith('%PDF');
});

it('shows and streams inline', function () {
    $invoice = Invoice::make()->addItem('A', 1);

    expect($invoice->show()->headers->get('Content-Disposition'))->toBe('inline; filename=invoice.pdf')
        ->and($invoice->stream('x')->headers->get('Content-Disposition'))->toBe('inline; filename=x.pdf');
});

it('appends .pdf only when it is missing and prefers the call argument', function () {
    $invoice = Invoice::make()->addItem('A', 1)->filename('from-setter');

    expect($invoice->pdfFilename())->toBe('from-setter.pdf')
        ->and($invoice->pdfFilename('Report.PDF'))->toBe('Report.PDF')
        ->and($invoice->pdfFilename('report.pdf'))->toBe('report.pdf')
        ->and($invoice->download('other')->headers->get('Content-Disposition'))->toBe('attachment; filename=other.pdf')
        ->and($invoice->filename(null)->pdfFilename())->toBe('invoice.pdf');
});

it('derives the default file name from the heading, number and locale', function () {
    expect(Invoice::make()->pdfFilename())->toBe('invoice.pdf')
        ->and(Invoice::make()->number('A/7')->pdfFilename())->toBe('invoice-a7.pdf')
        ->and(Invoice::creditNote()->number(5)->pdfFilename())->toBe('credit-note-5.pdf')
        ->and(Invoice::make()->locale('es')->number(4021)->pdfFilename())->toBe('factura-4021.pdf')
        ->and(Invoice::make('???')->pdfFilename())->toBe('invoice.pdf');
});

it('keeps the header safe for non ASCII and hostile names', function () {
    $invoice = Invoice::make()->addItem('A', 1);

    $header = $invoice->download('Factura ñandú 100%')->headers->get('Content-Disposition');
    expect($header)->toContain("filename*=utf-8''Factura%20%C3%B1and%C3%BA%20100%25.pdf")
        ->and($header)->toContain('filename=')->not->toContain('ñ');

    $header = $invoice->download("../../etc/pass\"wd\r\nX: y")->headers->get('Content-Disposition');
    expect($header)->not->toContain("\n")->not->toContain('/')->not->toContain('\\');
});

it('is returned from a route as an inline PDF', function () {
    Route::get('/invoice', fn () => Invoice::make()->number(9)->addItem('A', 1));

    $response = $this->get('/invoice');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=invoice-9.pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and((int) $response->headers->get('Content-Length'))->toBe(strlen((string) $response->getContent()));
});

it('renders the template as html for previews', function () {
    $html = Invoice::make()->addItem('Preview item', 3)->toHtml();

    expect($html)->toContain('<!DOCTYPE html>')->toContain('Preview item')
        ->and((string) Invoice::make()->addItem('A', 1)->toHtml())->not->toBeEmpty();
});

it('attaches to a mailable', function () {
    $invoice = Invoice::make()->number(1)->addItem('A', 1);
    $mailable = invoiceMail($invoice);

    // PDF bytes carry a creation timestamp, so Laravel's byte comparison (assertHasAttachment) cannot match them.
    $attachment = $invoice->toMailAttachment();

    expect($mailable->attachments())->toBe([$invoice])
        ->and($attachment)->toBeInstanceOf(Attachment::class)
        ->and($attachment->as)->toBe('invoice-1.pdf')
        ->and($attachment->mime)->toBe('application/pdf');
});

it('sends the PDF with the mail', function () {
    config(['mail.default' => 'array']);

    Mail::to('jane@example.com')->send(invoiceMail(Invoice::make()->number(1)->addItem('A', 1)));

    $message = Mail::mailer('array')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
    $attachment = $message->getAttachments()[0];

    expect($attachment->getFilename())->toBe('invoice-1.pdf')
        ->and($attachment->getMediaType().'/'.$attachment->getMediaSubtype())->toBe('application/pdf')
        ->and($attachment->getBody())->toStartWith('%PDF');
});

it('is recorded by Mail::fake', function () {
    Mail::fake();
    $invoice = Invoice::make()->addItem('A', 1);

    $mailable = invoiceMail($invoice);

    Mail::to('jane@example.com')->send($mailable);

    Mail::assertSent($mailable::class, fn (Mailable $mail): bool => $mail->attachments() === [$invoice]);
});

it('attaches to a mail notification message', function () {
    $message = (new MailMessage)->attach(Invoice::make()->number(2)->addItem('A', 1));

    expect($message->rawAttachments)->toHaveCount(1)
        ->and($message->rawAttachments[0]['name'])->toBe('invoice-2.pdf')
        ->and($message->rawAttachments[0]['data'])->toStartWith('%PDF')
        ->and($message->rawAttachments[0]['options']['mime'])->toBe('application/pdf');
});
