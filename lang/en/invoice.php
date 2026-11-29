<?php

declare(strict_types=1);

return [
    'types' => [
        'invoice' => 'Invoice',
        'quote' => 'Quote',
        'receipt' => 'Receipt',
        'credit_note' => 'Credit note',
        'proforma' => 'Proforma invoice',
    ],
    'stamps' => [
        'paid' => 'PAID',
        'void' => 'VOID',
    ],
    'date' => 'Date',
    'due_date' => 'Due date',
    'payment_date' => 'Payment date',
    'valid_until' => 'Valid until',
    'number' => 'Number',
    'business_details' => 'Business details',
    'customer_details' => 'Customer details',
    'no_business_details' => 'No business details',
    'no_customer_details' => 'No customer details',
    'items' => 'Items',
    'image' => 'Image',
    'id' => 'ID',
    'item' => 'Item',
    'price' => 'Price',
    'quantity' => 'Quantity',
    'line_total' => 'Total',
    'notes' => 'Notes',
    'totals' => 'Totals',
    'subtotal' => 'Subtotal',
    'tax_base' => 'Tax base',
    'total' => 'Total',
    'page_of' => ':page of :total',
];
