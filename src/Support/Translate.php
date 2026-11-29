<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Support;

/**
 * Looks up strings of the package's own `invoices::invoice` translation file
 * for PHP code (enums, the renderer); the Blade template uses `__()` directly.
 */
final class Translate
{
    /**
     * Translate `invoices::invoice.<key>` in the current application locale.
     *
     * @param  array<string, string>  $replace  `:placeholder` replacements.
     * @return string the translation, or the full key when it is missing or is not a string.
     */
    public static function label(string $key, array $replace = []): string
    {
        $value = trans('invoices::invoice.'.$key, $replace);

        return is_string($value) ? $value : 'invoices::invoice.'.$key;
    }
}
