<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use ConsoleTVs\Invoices\Support\Translate;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\Traits\Localizable;

/**
 * Turns an [Invoice] into a PDF with dompdf, using a locked down configuration.
 *
 * The invoice template is rendered to HTML by Blade and then laid out by
 * dompdf, both with the invoice's locale applied (labels, dates, numbers); the
 * application locale is restored when rendering ends, even when it throws.
 * Security invariants, none of which is configurable:
 *
 * - PHP execution inside templates (`isPhpEnabled`) is always off.
 * - TLS certificates of remote resources are always verified.
 *
 * What the application may tune, through the `invoices.pdf` config keys, is
 * whether remote images and CSS may be downloaded, from which hosts, and which
 * directories dompdf may read local files from.
 *
 * The service provider binds this class with those values; resolve it from the
 * container, or build one by hand in tests.
 *
 * Example:
 *
 *     $bytes = app(PdfRenderer::class)->output(Invoice::make()->addItem('Widget', 10));
 */
class PdfRenderer
{
    use Localizable {
        withLocale as private;
    }

    /**
     * @param  bool  $remoteEnabled  let dompdf download remote images and CSS.
     * @param  list<string>|null  $allowedRemoteHosts  hosts remote downloads are restricted to; null allows any.
     * @param  list<string>  $chroot  directories dompdf may read local files from.
     */
    public function __construct(
        protected ViewFactory $views,
        protected bool $remoteEnabled = true,
        protected ?array $allowedRemoteHosts = null,
        protected array $chroot = [],
    ) {}

    /**
     * Render the invoice's Blade template to HTML, with the invoice locale
     * applied. This is what [Invoice::toHtml()] returns and what dompdf lays out.
     */
    public function html(Invoice $invoice): string
    {
        return $this->withLocale($invoice->locale, fn (): string => $this->views->make('invoices::'.$invoice->template, ['invoice' => $invoice])->render());
    }

    /**
     * Render the invoice and return the laid out dompdf document, for callers
     * that need more than the bytes (page count, metadata).
     *
     * When the invoice has pagination enabled and the document has more than
     * one page, the translated "{PAGE_NUM} of {PAGE_COUNT}" is drawn at the
     * bottom of every page after the layout, in the invoice font. It replaces
     * the 1.x inline `<script type="text/php">`, which needed dompdf's PHP
     * execution; such a script in a published template is ignored.
     */
    public function render(Invoice $invoice): Dompdf
    {
        return $this->withLocale($invoice->locale, function () use ($invoice): Dompdf {
            $options = new Options;
            $options->set('isRemoteEnabled', $this->remoteEnabled);
            $options->set('isPhpEnabled', false);
            $options->set('chroot', $this->chroot);
            $options->setAllowedRemoteHosts($this->allowedRemoteHosts);

            $pdf = new Dompdf($options);
            $pdf->setPaper($invoice->paper, $invoice->orientation->value);
            $pdf->loadHtml($this->html($invoice));
            $pdf->render();

            $canvas = $pdf->getCanvas();

            if ($invoice->withPagination && $canvas->get_page_count() > 1) {
                $text = Translate::label('page_of', ['page' => '{PAGE_NUM}', 'total' => '{PAGE_COUNT}']);
                $font = $pdf->getFontMetrics()->get_font($invoice->font, 'normal');

                $canvas->page_text(($canvas->get_width() / 2) - (strlen($text) / 2), $canvas->get_height() - 20, $text, $font, 7, [0, 0, 0]);
            }

            return $pdf;
        });
    }

    /** Render the invoice and return the raw PDF bytes. */
    public function output(Invoice $invoice): string
    {
        return (string) $this->render($invoice)->output();
    }
}
