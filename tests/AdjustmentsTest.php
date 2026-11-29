<?php

declare(strict_types=1);

// Covers discounts and fees: calculation order, rounding and the printed totals block.

use ConsoleTVs\Invoices\Discount;
use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\InvalidAdjustment;
use ConsoleTVs\Invoices\Exceptions\InvalidNumber;
use ConsoleTVs\Invoices\Fee;
use ConsoleTVs\Invoices\Invoice;

/** An invoice whose every adjustment rounds: subtotal 33.33, discounts 3.33 + 5.00, fees 1.01 and 2.50. */
function adjusted(): Invoice
{
    return Invoice::make()
        ->addItem('Item', '33.33')
        ->discount('Early payment', 10)               // 3.333 -> 3.33
        ->discount('Loyalty', 15)                     // 4.9995 -> 5.00, on the subtotal, not on the remainder
        ->fee('Delivery', '1.005')                    // taxable, 1.005 -> 1.01
        ->fee('Deposit', 2.5, taxable: false)
        ->taxRate('VAT', 21);                         // 21% of 26.01 = 5.4621 -> 5.46
}

it('calculates in the documented order', function () {
    $invoice = adjusted();

    expect($invoice->subtotal())->toBe('33.33')
        ->and($invoice->discountTotal())->toBe('8.33')
        ->and($invoice->feeTotal())->toBe('3.51')
        ->and($invoice->taxBase())->toBe('26.01')   // 33.33 - 8.33 + 1.01
        ->and($invoice->taxTotal())->toBe('5.46')
        ->and($invoice->total())->toBe('33.97');    // 26.01 + 5.46 + 2.50
});

it('changes nothing without discounts and fees', function () {
    $invoice = Invoice::make()->addItem('A', '10.25', 2)->taxRate('VAT', 21);

    expect($invoice->discountTotal())->toBe('0.00')
        ->and($invoice->feeTotal())->toBe('0.00')
        ->and($invoice->taxBase())->toBe($invoice->subtotal())
        ->and($invoice->total())->toBe('24.81');
});

it('applies fixed discounts and taxes on the tax base', function () {
    $invoice = Invoice::make()->addItem('A', 100)
        ->discount('Voucher', 5, TaxType::Fixed)
        ->taxRate('VAT', 10)
        ->taxRate('Levy', 2, 'fixed');

    expect($invoice->taxBase())->toBe('95.00')
        ->and($invoice->taxTotal())->toBe('11.50')   // 9.50 + 2.00
        ->and($invoice->total())->toBe('106.50');
});

it('taxes taxable fees but not the others', function () {
    $taxable = Invoice::make()->addItem('A', 100)->fee('Delivery', 10)->taxRate('VAT', 20);
    $untaxed = Invoice::make()->addItem('A', 100)->fee('Delivery', 10, false)->taxRate('VAT', 20);

    expect($taxable->tax($taxable->taxRates[0]))->toBe('22.00')->and($taxable->total())->toBe('132.00')
        ->and($untaxed->tax($untaxed->taxRates[0]))->toBe('20.00')->and($untaxed->total())->toBe('130.00');
});

it('always adds up as printed, whatever the amounts', function () {
    mt_srand(7);

    foreach (range(1, 200) as $case) {
        $invoice = Invoice::make()->decimals(mt_rand(0, 3));
        foreach (range(1, mt_rand(1, 4)) as $i) {
            $invoice->addItem("Item $i", mt_rand(1, 99999) / 1000, mt_rand(1, 5));
        }
        foreach (range(0, mt_rand(0, 2)) as $i) {
            $invoice->discount("D$i", mt_rand(0, 3000) / 100, mt_rand(0, 1) ? 'percentage' : 'fixed');
            $invoice->fee("F$i", mt_rand(0, 99999) / 1000, (bool) mt_rand(0, 1));
        }
        $invoice->taxRate('A', mt_rand(0, 2500) / 100)->taxRate('B', mt_rand(0, 999) / 100, 'fixed');

        $decimals = $invoice->decimals;
        $sum = fn (array $items, callable $amount): string => array_reduce($items, fn (string $carry, $item): string => bcadd($carry, $amount($item), $decimals), bcadd('0', '0', $decimals));
        $taxableFees = array_filter($invoice->fees, fn (Fee $fee): bool => $fee->taxable);
        $otherFees = array_filter($invoice->fees, fn (Fee $fee): bool => !$fee->taxable);

        $base = bcadd(bcsub($invoice->subtotal(), $sum($invoice->discounts, $invoice->discountAmount(...)), $decimals), $sum($taxableFees, $invoice->feeAmount(...)), $decimals);

        expect($invoice->taxBase())->toBe($base)
            ->and($invoice->taxTotal())->toBe($sum($invoice->taxRates, $invoice->tax(...)))
            ->and($invoice->total())->toBe(bcadd(bcadd($base, $invoice->taxTotal(), $decimals), $sum($otherFees, $invoice->feeAmount(...)), $decimals))
            ->and($invoice->feeTotal())->toBe(bcadd($sum($taxableFees, $invoice->feeAmount(...)), $sum($otherFees, $invoice->feeAmount(...)), $decimals));
    }
});

it('keeps huge amounts exact', function () {
    $invoice = Invoice::make()->addItem('Big', '12345678901234567890.12')->discount('Off', 50)->fee('Fee', '0.01')->taxRate('VAT', 10);

    expect($invoice->discountTotal())->toBe('6172839450617283945.06')
        ->and($invoice->taxBase())->toBe('6172839450617283945.07')
        ->and($invoice->taxTotal())->toBe('617283945061728394.51')
        ->and($invoice->total())->toBe('6790123395679012339.58');
});

it('accepts value objects and rejects negative or malformed amounts', function () {
    $invoice = Invoice::make()->addItem('A', 50)->discount(Discount::percentage('P', 10))->discount(Discount::fixed('F', 1))->fee(new Fee('X', 2));

    expect($invoice->discounts)->toHaveCount(2)->and($invoice->fees)->toHaveCount(1)
        ->and($invoice->total())->toBe('46.00')
        ->and(fn () => Invoice::make()->discount('Bad', -1))->toThrow(InvalidAdjustment::class, 'use a fee')
        ->and(fn () => Invoice::make()->fee('Bad', -1))->toThrow(InvalidAdjustment::class, 'use a discount')
        ->and(fn () => Invoice::make()->fee('Bad', '1,5'))->toThrow(InvalidNumber::class)
        ->and(fn () => Invoice::make()->discount('Bad', 1, 'weird'))->toThrow(ConsoleTVs\Invoices\Exceptions\UnknownTaxType::class);
});

it('prints discounts as negative lines and the tax base only when it differs', function () {
    $html = (new NoIntlInvoice)->addItem('Item', '33.33')->discount('Early payment', 10)->fee('Delivery', 4)->taxRate('VAT', 21)->toHtml();

    expect($html)->toContain('Early payment (10%)')->toContain('-3.33 €')
        ->toContain('Delivery')->toContain('Tax base')->toContain('34.00 €');   // 33.33 - 3.33 + 4

    $plain = (new NoIntlInvoice)->addItem('Item', 5)->taxRate('VAT', 21)->toHtml();
    expect($plain)->not->toContain('Tax base')->not->toContain('-0');
});

it('prints a fee that is not taxable after the taxes', function () {
    $html = (new NoIntlInvoice)->addItem('Item', 100)->fee('Deposit', 20, false)->taxRate('VAT', 10)->toHtml();

    expect(strpos($html, 'VAT'))->toBeLessThan((int) strpos($html, 'Deposit'))
        ->and($html)->not->toContain('Tax base')->toContain('130.00 €');
});

it('prints every printed line of the totals so they add up', function () {
    $invoice = adjusted();
    $html = $invoice->toHtml();

    foreach (['33.33', '3.33', '5.00', '1.01', '26.01', '5.46', '2.50', '33.97'] as $amount) {
        expect($html)->toContain($amount);
    }
});
