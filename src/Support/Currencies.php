<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Support;

use ConsoleTVs\Invoices\Exceptions\UnknownCurrency;

/**
 * Lookup of the currency table shipped in `resources/currencies.json`.
 *
 * The file is decoded once per process and shared by every invoice, since
 * templates ask for the symbol on every row.
 */
final class Currencies
{
    /** @var array<array-key, mixed>|null */
    private static ?array $table = null;

    /**
     * Return the symbol of a currency, e.g. `€` for `EUR`. Doubles as the
     * validity check for a currency code.
     *
     * @param  string  $code  ISO 4217 code, upper case.
     *
     * @throws UnknownCurrency when the code is not in the table.
     * @throws \JsonException when the shipped file is corrupt.
     */
    public static function symbol(string $code): string
    {
        self::$table ??= (array) json_decode(
            (string) file_get_contents(__DIR__.'/../../resources/currencies.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $currency = self::$table[$code] ?? null;

        return is_array($currency) && is_string($currency['symbol'] ?? null) ? $currency['symbol'] : throw UnknownCurrency::for($code);
    }
}
