<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    |
    | This value is the default currency that is going to be used in invoices.
    | You can change it on each invoice individually.
    */

    'currency' => 'EUR',

    /*
    |--------------------------------------------------------------------------
    | Default Decimal Precision
    |--------------------------------------------------------------------------
    |
    | This value is the default decimal precision that is going to be used
    | to perform all the calculations.
    */

   'decimals' => 2,

   
   /*
   |--------------------------------------------------------------------------
   | Default Invoice Logo
   |--------------------------------------------------------------------------
   |
   | This value is the default invoice logo that is going to be used in invoices.
   | It can be an absolute URL, a path relative to public_path() or an absolute
   | file path. Null (the default) renders no logo.
   | You can change it on each invoice individually.
   */

  'logo' => null,

  /*
  |--------------------------------------------------------------------------
  | Default Invoice Logo Height
  |--------------------------------------------------------------------------
  |
  | This value is the default invoice logo height that is going to be used in invoices.
  | You can change it on each invoice individually.
  */

 'logo_height' => 60,

  /*
  |--------------------------------------------------------------------------
  | Default Invoice Buissness Details
  |--------------------------------------------------------------------------
  |
  | This value is going to be the default attribute displayed in
  | the customer model.
  */

  'business_details' => [
      'name'        => env('APP_NAME', 'My Company'),
      'id'          => '1234567890',
      'phone'       => '+34 123 456 789',
      'location'    => 'Main Street 1st',
      'zip'         => '08241',
      'city'        => 'Barcelona',
      'country'     => 'Spain',
  ],

  /*
  |--------------------------------------------------------------------------
  | Default Invoice Footnote
  |--------------------------------------------------------------------------
  |
  | This value is going to be at the end of the document, sometimes telling you
  | some copyright message or simple legal terms.
  */

  'footnote' => '',

  /*
  |--------------------------------------------------------------------------
  | Default Tax Rates
  |--------------------------------------------------------------------------
  |
  | This array group multiple tax rates.
  |
  | The tax type accepted values are: 'percentage' and 'fixed'.
  | The percentage type calculates the tax depending on the invoice price, and
  | the fixed type simply adds a fixed ammount to the total price.
  | You can't mix percentage and fixed tax rates.
  */
  'tax_rates' => [
    [
        'name'      => '',
        'tax'       => 0,
        'tax_type'  => 'percentage',
    ],
  ],
  
  /*
  | Default Invoice Due Date
  |--------------------------------------------------------------------------
  |
  | This value is the default due date that is going to be used in invoices.
  | You can change it on each invoice individually.
  | You can set it null to remove the due date on all invoices.
  | Use a relative string (like '+3 months') so it is resolved when each invoice
  | is created, not when the config is loaded or cached; an absolute date
  | string also works.
  */
  'due_date' => '+3 months',

  /*
  | Default pagination parameter
  |--------------------------------------------------------------------------
  |
  | This value is the default pagination parameter.
  | If true and page count are higher than 1, pagination will show at the bottom.
  */
  'with_pagination' => true,

  /*
  | Duplicate header parameter
  |--------------------------------------------------------------------------
  |
  | This value is the default header parameter.
  | If true header will be duplicated on each page.
  */
  'duplicate_header' => false,

  /*
  | Date format
  |--------------------------------------------------------------------------
  |
  | Carbon isoFormat string used to print the invoice and due dates.
  */
  'date_format' => 'dddd D MMMM YYYY',

  /*
  | Paper size and orientation
  |--------------------------------------------------------------------------
  |
  | Any paper name known by dompdf ('letter', 'a4', ...) and 'portrait' or
  | 'landscape'. You can change them on each invoice with ->paper().
  */
  'paper' => 'letter',

  'orientation' => 'portrait',

  /*
  | PDF renderer security
  |--------------------------------------------------------------------------
  |
  | remote_enabled:       let dompdf download remote images/CSS (logo and item
  |                       images given as http(s) URLs). Set to false if you
  |                       only use local files or data URIs.
  | allowed_remote_hosts: null allows any host; an array such as
  |                       ['cdn.example.com'] restricts remote downloads.
  | chroot:               directories dompdf may read local files from. Null
  |                       means [public_path(), storage_path('app')].
  */
  'pdf' => [
      'remote_enabled'       => true,
      'allowed_remote_hosts' => null,
      'chroot'               => null,
  ],

];
