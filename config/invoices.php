<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    |
    | ISO 4217 code of the currency invoices use unless you call ->currency().
    | The known codes are listed in resources/currencies.json.
    |
    */

    'currency' => 'EUR',

    /*
    |--------------------------------------------------------------------------
    | Default Decimal Precision
    |--------------------------------------------------------------------------
    |
    | Number of decimals every amount is rounded (half-up) to and printed with.
    | Accepted values: 0 to 20. Change it per invoice with ->decimals().
    |
    */

    'decimals' => 2,

    /*
    |--------------------------------------------------------------------------
    | Default Invoice Logo
    |--------------------------------------------------------------------------
    |
    | An absolute URL, a path relative to public_path() or an absolute file
    | path. Null (the default) renders no logo. Change it per invoice with
    | ->logo().
    |
    */

    'logo' => null,

    /*
    |--------------------------------------------------------------------------
    | Default Invoice Logo Height
    |--------------------------------------------------------------------------
    |
    | Height of the logo in CSS pixels. Change it per invoice with
    | ->logo($url, $height).
    |
    */

    'logo_height' => 60,

    /*
    |--------------------------------------------------------------------------
    | Default Business Details
    |--------------------------------------------------------------------------
    |
    | The issuer printed on every invoice. Every key is optional: name, id,
    | phone, email, address, zip, city, country and extra (a list of free form
    | lines). `location` is accepted as the old name of `address`. Change it per
    | invoice with ->business().
    |
    */

    'business_details' => [
        'name' => env('APP_NAME', 'My Company'),
        'id' => '1234567890',
        'phone' => '+34 123 456 789',
        'address' => 'Main Street 1st',
        'zip' => '08241',
        'city' => 'Barcelona',
        'country' => 'Spain',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Invoice Footnote
    |--------------------------------------------------------------------------
    |
    | Text printed at the end of the document, such as a copyright message or
    | legal terms. Empty prints nothing. Change it per invoice with ->footnote().
    |
    */

    'footnote' => '',

    /*
    |--------------------------------------------------------------------------
    | Default Tax Rates
    |--------------------------------------------------------------------------
    |
    | Taxes added to every invoice, each an array with `name`, `tax` and
    | `tax_type`. The type is 'percentage' (a percentage of the subtotal) or
    | 'fixed' (an amount added as is). Example:
    |
    |     ['name' => 'VAT', 'tax' => 21, 'tax_type' => 'percentage'],
    |
    | Replace them per invoice with ->taxRates() or add one with ->taxRate().
    |
    */

    'tax_rates' => [],

    /*
    |--------------------------------------------------------------------------
    | Default Due Date
    |--------------------------------------------------------------------------
    |
    | Anything Carbon can parse, or null for no due date. Prefer a relative
    | string such as '+3 months': it is resolved when each invoice is created,
    | not when the config is loaded or cached. Change it per invoice with
    | ->dueDate().
    |
    */

    'due_date' => '+3 months',

    /*
    |--------------------------------------------------------------------------
    | Default Pagination
    |--------------------------------------------------------------------------
    |
    | When true, "1 of 3" is printed at the bottom of every page of documents
    | with more than one page. Change it per invoice with ->withPagination().
    |
    */

    'with_pagination' => true,

    /*
    |--------------------------------------------------------------------------
    | Default Header Duplication
    |--------------------------------------------------------------------------
    |
    | When true, the header is repeated on every page. Change it per invoice
    | with ->duplicateHeader().
    |
    */

    'duplicate_header' => false,

    /*
    |--------------------------------------------------------------------------
    | Date Format
    |--------------------------------------------------------------------------
    |
    | Carbon isoFormat string used to print the invoice and due dates, in the
    | invoice locale (->locale(), the application locale by default).
    |
    */

    'date_format' => 'dddd D MMMM YYYY',

    /*
    |--------------------------------------------------------------------------
    | Font
    |--------------------------------------------------------------------------
    |
    | CSS font family of the document. 'Helvetica' is a PDF core font: nothing
    | is embedded, so files are small, but it only covers Latin (Western
    | European) text. Use 'DejaVu Sans' (bundled with dompdf, larger files) for
    | Cyrillic, Greek and other scripts. Change it per invoice with ->font().
    |
    */

    'font' => 'Helvetica',

    /*
    |--------------------------------------------------------------------------
    | Paper Size and Orientation
    |--------------------------------------------------------------------------
    |
    | Any paper name known by dompdf ('letter', 'a4', ...) or [0, 0, width,
    | height] in points, and 'portrait' or 'landscape'. Change them per invoice
    | with ->paper().
    |
    */

    'paper' => 'letter',

    'orientation' => 'portrait',

    /*
    |--------------------------------------------------------------------------
    | PDF Renderer Security
    |--------------------------------------------------------------------------
    |
    | PHP execution in templates is always disabled and TLS certificates are
    | always verified; these are the keys you may tune.
    |
    | remote_enabled:       let dompdf download remote images and CSS (logo and
    |                       item images given as http(s) URLs). Set it to false
    |                       if you only use local files or data URIs.
    | allowed_remote_hosts: null allows any host; an array such as
    |                       ['cdn.example.com'] restricts remote downloads.
    | chroot:               directories dompdf may read local files from. Null
    |                       means [public_path(), storage_path('app')].
    |
    */

    'pdf' => [
        'remote_enabled' => true,
        'allowed_remote_hosts' => null,
        'chroot' => null,
    ],

];
