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

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\View;

/**
 * This is the PDF class.
 *
 * It renders an invoice template to HTML and turns it into a PDF with dompdf,
 * using a locked down configuration: PHP execution inside templates is off,
 * file access is restricted to a chroot and remote fetching is configurable
 * through the `invoices.pdf.*` config keys.
 *
 * @author Erik Campobadal <soc@erik.cat>
 */
class PDF
{
    /**
     * Generate the PDF.
     *
     * Config read here (all under `invoices.pdf`): `remote_enabled` (bool,
     * default true) lets dompdf download remote images and CSS;
     * `allowed_remote_hosts` (array|null) restricts those downloads to the
     * listed hosts; `chroot` (array|string|null) lists the directories dompdf
     * may read local files from, defaulting to public_path() and
     * storage_path('app'). TLS certificates are always verified.
     *
     * When the invoice has pagination enabled and the document has more than
     * one page, "{PAGE_NUM} of {PAGE_COUNT}" is drawn at the bottom of every
     * page after rendering. This replaces the 1.x inline `<script type="text/php">`,
     * which required dompdf's PHP execution (a remote code execution risk), so a
     * published 1.x template that still contains that script keeps working but
     * the script itself is ignored.
     *
     * Example:
     *
     *     $dompdf = PDF::generate(Invoice::make()->addItem('Widget', 10), 'default');
     *     $bytes = $dompdf->output();
     *
     * @method generate
     *
     * @param ConsoleTVs\Invoices\Classes\Invoice $invoice
     * @param string                              $template
     *
     * @return Dompdf\Dompdf the rendered document, ready for output() or stream().
     */
    public static function generate(Invoice $invoice, $template = 'default')
    {
        $template = strtolower($template);

        $options = new Options();

        $options->set('isRemoteEnabled', (bool) config('invoices.pdf.remote_enabled', true));
        $options->set('isPhpEnabled', false);
        $options->set('chroot', config('invoices.pdf.chroot') ?? [public_path(), storage_path('app')]);
        $options->setAllowedRemoteHosts(config('invoices.pdf.allowed_remote_hosts'));

        $pdf = new Dompdf($options);
        $pdf->setPaper($invoice->paper, $invoice->orientation);

        $pdf->loadHtml(View::make('invoices::'.$template, ['invoice' => $invoice])->render());
        $pdf->render();

        $canvas = $pdf->getCanvas();

        if ($invoice->with_pagination && $canvas->get_page_count() > 1) {
            $text = '{PAGE_NUM} of {PAGE_COUNT}';
            $font = $pdf->getFontMetrics()->get_font('DejaVu Sans', 'normal');

            $canvas->page_text(($canvas->get_width() / 2) - (strlen($text) / 2), $canvas->get_height() - 20, $text, $font, 7, [0, 0, 0]);
        }

        return $pdf;
    }
}
