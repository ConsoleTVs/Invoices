<?php

declare(strict_types=1);

// Covers the Item, TaxRate and Party value objects and the enums behind them.

use ConsoleTVs\Invoices\Enums\Orientation;
use ConsoleTVs\Invoices\Enums\TaxType;
use ConsoleTVs\Invoices\Exceptions\InvalidItem;
use ConsoleTVs\Invoices\Exceptions\InvalidNumber;
use ConsoleTVs\Invoices\Exceptions\InvalidOrientation;
use ConsoleTVs\Invoices\Exceptions\UnknownTaxType;
use ConsoleTVs\Invoices\Item;
use ConsoleTVs\Invoices\Party;
use ConsoleTVs\Invoices\TaxRate;

it('normalises item numbers and ids', function () {
    $item = new Item('Widget', 10.25, '2', 15, 'a.png', 'desc');

    expect($item->price)->toBe('10.25')
        ->and($item->quantity)->toBe('2')
        ->and($item->id)->toBe('15')
        ->and($item->imageUrl)->toBe('a.png')
        ->and($item->description)->toBe('desc')
        ->and((new Item('A', 1))->quantity)->toBe('1')
        ->and((new Item('A', 1, 1, ''))->id)->toBeNull();
});

it('builds items from arrays', function () {
    $item = Item::fromArray(['name' => 'W', 'price' => '1.50', 'quantity' => 3, 'imageUrl' => 'x.png']);

    expect($item->name)->toBe('W')->and($item->price)->toBe('1.50')->and($item->quantity)->toBe('3')->and($item->imageUrl)->toBe('x.png');
    expect(fn () => Item::fromArray(['price' => 1]))->toThrow(InvalidItem::class, 'name');
    expect(fn () => Item::fromArray(['name' => 'x']))->toThrow(InvalidItem::class, 'price');
    expect(fn () => new Item('x', '1,5'))->toThrow(InvalidNumber::class);
});

it('is immutable', function () {
    $item = new Item('A', 1);

    expect(fn () => $item->price = '2')->toThrow(Error::class);
});

it('builds tax rates in all supported ways', function () {
    expect(TaxRate::percentage('VAT', 21)->type)->toBe(TaxType::Percentage)
        ->and(TaxRate::fixed('Fee', '2.50')->rate)->toBe('2.50')
        ->and(new TaxRate('X', 1, 'fixed')->type)->toBe(TaxType::Fixed);

    $legacy = TaxRate::fromArray(['name' => 'VAT', 'tax' => 21, 'tax_type' => 'percentage']);
    $modern = TaxRate::fromArray(['name' => 'VAT', 'rate' => 21, 'type' => TaxType::Fixed]);

    expect($legacy->rate)->toBe('21')->and($legacy->type)->toBe(TaxType::Percentage)
        ->and($modern->type)->toBe(TaxType::Fixed)
        ->and(TaxRate::fromArray([])->rate)->toBe('0');
    expect(fn () => TaxRate::percentage('x', 'abc'))->toThrow(InvalidNumber::class);
    expect(fn () => new TaxRate('x', 1, 'nope'))->toThrow(UnknownTaxType::class, 'nope');
});

it('lists the lines of a party in display order', function () {
    $party = Party::fromArray([
        'name' => 'Jane Doe',
        'id' => '12345678A',
        'phone' => '+34 123',
        'email' => 'jane@example.com',
        'location' => 'Unknown Street 1st',
        'zip' => '08241',
        'city' => 'Manresa',
        'country' => 'Spain',
        'extra' => ['VAT: ES1', '', 'Floor 2'],
    ]);

    expect($party->lines('ID'))->toBe([
        'Jane Doe', 'ID: 12345678A', '+34 123', 'jane@example.com', 'Unknown Street 1st', '08241 Manresa Spain', 'VAT: ES1', 'Floor 2',
    ])->and($party->address)->toBe('Unknown Street 1st')
        ->and($party->lines()[1])->toBe('12345678A');
});

it('skips blank and partial party fields', function () {
    expect(Party::fromArray(['name' => '  ', 'city' => 'Manresa', 'unknown' => 'x', 'phone' => ['bad']])->lines())->toBe(['Manresa'])
        ->and(Party::fromArray([])->isEmpty())->toBeTrue()
        ->and((new Party(name: 'A'))->isEmpty())->toBeFalse();
});

it('resolves enums from strings and rejects unknown values', function () {
    expect(Orientation::fromInput('landscape'))->toBe(Orientation::Landscape)
        ->and(Orientation::fromInput(Orientation::Portrait))->toBe(Orientation::Portrait)
        ->and(TaxType::fromInput('fixed'))->toBe(TaxType::Fixed);
    expect(fn () => Orientation::fromInput('x'))->toThrow(InvalidOrientation::class);
    expect(fn () => TaxType::fromInput('x'))->toThrow(UnknownTaxType::class);
});
