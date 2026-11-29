<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use ConsoleTVs\Invoices\Exceptions\InvalidItem;
use ConsoleTVs\Invoices\Support\Money;

/**
 * A line of an invoice: what was sold, at which unit price and how many.
 *
 * The price and quantity are validated and stored as plain decimal strings (see
 * [Support\Money::parse()]), so nothing is lost to float conversion. The
 * line total depends on the invoice decimals, so it is not stored here: ask
 * [Invoice::lineTotal()].
 *
 * Example:
 *
 *     $item = new Item('Widget', price: '10.25', quantity: 2, id: 'SKU-1');
 *     $item->price;    // "10.25"
 *     $item->quantity; // "2"
 */
final readonly class Item
{
    /**
     * Unit price as a plain decimal string.
     *
     * @var numeric-string
     */
    public string $price;

    /**
     * Quantity as a plain decimal string; fractions (`'1.5'` hours) are fine.
     *
     * @var numeric-string
     */
    public string $quantity;

    /** SKU or reference; null when the item has none (empty strings become null). */
    public ?string $id;

    /**
     * @param  int|float|string  $price  unit price, e.g. `10.25` or `'10.25'`.
     * @param  int|float|string  $quantity  how many units.
     * @param  string|null  $imageUrl  absolute URL, data URI, or a path relative to `public_path()`.
     *
     * @throws Exceptions\InvalidNumber when the price or quantity is not a plain number.
     */
    public function __construct(
        public string $name,
        int|float|string $price,
        int|float|string $quantity = 1,
        int|string|null $id = null,
        public ?string $imageUrl = null,
        public ?string $description = null,
    ) {
        $this->price = Money::parse($price, 'price');
        $this->quantity = Money::parse($quantity, 'quantity');
        $this->id = $id === null || $id === '' ? null : (string) $id;
    }

    /**
     * Build an item from an array with the keys `name` and `price` (required)
     * and `quantity`, `id`, `imageUrl`, `description`.
     *
     * @param  array<array-key, mixed>  $data
     *
     * @throws InvalidItem when `name` is missing or not a string, or `price` is missing.
     * @throws Exceptions\InvalidNumber when the price or quantity is not a plain number.
     */
    public static function fromArray(array $data): self
    {
        $name = $data['name'] ?? null;
        $id = $data['id'] ?? null;
        $imageUrl = $data['imageUrl'] ?? null;
        $description = $data['description'] ?? null;

        return new self(
            name: is_string($name) ? $name : throw InvalidItem::missing('name'),
            price: Money::parse($data['price'] ?? throw InvalidItem::missing('price'), 'price'),
            quantity: Money::parse($data['quantity'] ?? 1, 'quantity'),
            id: is_int($id) || is_string($id) ? $id : null,
            imageUrl: is_string($imageUrl) ? $imageUrl : null,
            description: is_string($description) ? $description : null,
        );
    }
}
