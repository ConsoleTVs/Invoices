<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use Stringable;

/**
 * One side of an invoice: the business that issues it or the customer that
 * receives it.
 *
 * Every field is optional and blank strings count as missing, so a party built
 * from a partial array only prints the lines it has. Use [lines()] for the
 * display order shared by all templates.
 *
 * Example:
 *
 *     $customer = Party::fromArray([
 *         'name' => 'Jane Doe',
 *         'address' => 'C / Unknown Street 1st',
 *         'city' => 'Manresa',
 *         'extra' => ['VAT: ES12345678A'],
 *     ]);
 *
 *     $customer->lines(); // ['Jane Doe', 'C / Unknown Street 1st', 'Manresa', 'VAT: ES12345678A']
 */
final readonly class Party
{
    /**
     * @param  list<string>  $extra  free form lines printed after the standard ones.
     */
    public function __construct(
        public ?string $name = null,
        public ?string $id = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $address = null,
        public ?string $zip = null,
        public ?string $city = null,
        public ?string $country = null,
        public array $extra = [],
    ) {}

    /**
     * Build a party from the array form used by `config('invoices.business_details')`
     * and by 1.x: `name`, `id`, `phone`, `email`, `address` (`location` is accepted
     * as its old name), `zip`, `city`, `country` and `extra` (a list of lines).
     * Unknown keys are ignored.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $extra = is_array($data['extra'] ?? null) ? $data['extra'] : [];

        return new self(
            name: self::text($data['name'] ?? null),
            id: self::text($data['id'] ?? null),
            phone: self::text($data['phone'] ?? null),
            email: self::text($data['email'] ?? null),
            address: self::text($data['address'] ?? $data['location'] ?? null),
            zip: self::text($data['zip'] ?? null),
            city: self::text($data['city'] ?? null),
            country: self::text($data['country'] ?? null),
            extra: array_values(array_filter(array_map(self::text(...), $extra))),
        );
    }

    /**
     * The non-empty lines to print, in display order: name, id, phone, email,
     * address, `zip city country`, then the extra lines.
     *
     * The package does not hard-code any language: pass the translated label of
     * the id (the default template passes `__('invoices::invoice.id')`) to print
     * `ID: 12345678A`, or leave it null to print the bare id.
     *
     * Example:
     *
     *     $party->lines('NIF'); // ['Jane Doe', 'NIF: 12345678A', ...]
     *
     * @param  string|null  $idLabel  text printed before the id, followed by `: `.
     * @return list<string>
     */
    public function lines(?string $idLabel = null): array
    {
        $locality = trim(implode(' ', array_filter([$this->zip, $this->city, $this->country])));

        return array_values(array_filter([
            $this->name,
            $this->id === null || $idLabel === null ? $this->id : $idLabel.': '.$this->id,
            $this->phone,
            $this->email,
            $this->address,
            $locality,
            ...$this->extra,
        ], fn (?string $line): bool => $line !== null && $line !== ''));
    }

    /** Whether there is nothing to print, so templates can show a placeholder. */
    public function isEmpty(): bool
    {
        return $this->lines() === [];
    }

    /** Trim a scalar or stringable value; anything else, or a blank, becomes null. */
    private static function text(mixed $value): ?string
    {
        if (!is_scalar($value) && !$value instanceof Stringable) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
