<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Support;

use ConsoleTVs\Invoices\Exceptions\InvalidNumber;

/**
 * Decimal arithmetic on plain numeric strings, the only place invoice amounts
 * are calculated.
 *
 * Amounts are strings such as `'-1234.50'`, never floats, so values beyond
 * float precision stay exact. Products and quotients are computed at the exact
 * scale their operands need and are rounded once, half-up (away from zero),
 * by [round()]. bcmath only truncates, which is why rounding adds half a unit of
 * the last kept digit first.
 *
 * Every method is pure; the class cannot be instantiated.
 */
final class Money
{
    /**
     * Most decimals an invoice may keep. It bounds the working scale of bcmath
     * (a product has up to twice the digits of its operands) to something cheap.
     */
    public const int MAX_DECIMALS = 20;

    /**
     * Significant digits an IEEE 754 double keeps exactly when printed back as a
     * decimal (`DBL_DIG`).
     */
    public const int FLOAT_SAFE_DIGITS = 15;

    /**
     * Normalise a user supplied number to a plain decimal string bcmath accepts.
     *
     * Ints, floats (including ones whose string form is scientific, `1.0E-5`)
     * and numeric strings are accepted. A float is rendered with 14 decimals and
     * stripped of trailing zeros, which hides binary noise such as
     * `0.1 + 0.2 = 0.30000000000000004`. Decimal strings are kept digit for digit.
     *
     * @param  string  $field  what is being parsed, used in the exception message.
     * @return numeric-string e.g. `'10'`, `'-0.5'`, `'8333.325'`.
     *
     * @throws InvalidNumber when the value is not a plain number (thousands
     *                       separators, text, NaN, INF, arrays, null...).
     */
    public static function parse(mixed $value, string $field): string
    {
        $plain = null;

        if (is_int($value)) {
            $plain = (string) $value;
        } elseif (is_string($value) && preg_match('/^([+-]?)(\d+(?:\.\d+)?|\.\d+)$/D', trim($value), $matches)) {
            $number = str_starts_with($matches[2], '.') ? '0'.$matches[2] : $matches[2];
            $plain = $matches[1] === '-' ? '-'.$number : $number;
        } elseif ((is_float($value) || is_string($value)) && is_numeric($value) && is_finite((float) $value)) {
            $plain = rtrim(rtrim(sprintf('%.14F', (float) $value), '0'), '.');
        }

        return $plain !== null && is_numeric($plain) ? $plain : throw InvalidNumber::for($field, $value);
    }

    /**
     * Round a decimal string half-up (away from zero) to `$decimals` digits.
     *
     * @param  numeric-string  $value  any plain decimal string, of any scale.
     * @return numeric-string exactly `$decimals` decimals; never `-0.00`.
     */
    public static function round(string $value, int $decimals): string
    {
        $half = bcdiv('5', bcpow('10', (string) ($decimals + 1)), $decimals + 1);

        return $value[0] === '-' ? bcsub($value, $half, $decimals) : bcadd($value, $half, $decimals);
    }

    /**
     * Multiply two decimal strings without losing any digit.
     *
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     * @return numeric-string the exact product, unrounded.
     */
    public static function multiply(string $a, string $b): string
    {
        return bcmul($a, $b, self::scale($a) + self::scale($b));
    }

    /**
     * Take a percentage of an amount without losing any digit.
     *
     * @param  numeric-string  $amount
     * @param  numeric-string  $rate  `'21'` for 21%.
     * @return numeric-string the exact result, unrounded.
     */
    public static function percentage(string $amount, string $rate): string
    {
        $product = self::multiply($amount, $rate);

        return bcdiv($product, '100', self::scale($product) + 2);
    }

    /**
     * Add two amounts that are already rounded to `$decimals`.
     *
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     * @return numeric-string exactly `$decimals` decimals.
     */
    public static function add(string $a, string $b, int $decimals): string
    {
        return bcadd($a, $b, $decimals);
    }

    /**
     * Subtract two amounts that are already rounded to `$decimals`.
     *
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     * @return numeric-string exactly `$decimals` decimals.
     */
    public static function subtract(string $a, string $b, int $decimals): string
    {
        return bcsub($a, $b, $decimals);
    }

    /**
     * Flip the sign of an amount, used to print discounts as negative lines.
     * Zero stays unsigned, so `'0.00'` never becomes `'-0.00'`.
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    public static function negate(string $value): string
    {
        $scale = self::scale($value);

        return bccomp($value, '0', $scale) === 0 ? $value : bcmul($value, '-1', $scale);
    }

    /**
     * Whether a decimal string survives a trip through a float unchanged, which
     * is the case up to [FLOAT_SAFE_DIGITS] significant digits. Locale aware
     * formatters (`Number::currency()`) only take floats, so anything longer
     * has to be formatted by [format()] instead of silently losing digits.
     *
     * @param  numeric-string  $value
     */
    public static function fitsFloat(string $value): bool
    {
        return strlen(ltrim(str_replace(['-', '.'], '', $value), '0')) <= self::FLOAT_SAFE_DIGITS;
    }

    /**
     * Format a decimal string for display: rounded half-up to `$decimals`, `,`
     * as thousands separator and `.` as decimal point. No float is involved, so
     * `'12345678901234567890.125'` prints every digit.
     *
     * Example:
     *
     *     Money::format('1234567.891', 2); // "1,234,567.89"
     *
     * @param  numeric-string  $value
     */
    public static function format(string $value, int $decimals): string
    {
        $rounded = self::round($value, $decimals);
        $sign = $rounded[0] === '-' ? '-' : '';
        $unsigned = ltrim($rounded, '-');
        $point = strpos($unsigned, '.');
        $integer = $point === false ? $unsigned : substr($unsigned, 0, $point);

        return $sign.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integer).($point === false ? '' : substr($unsigned, $point));
    }

    /** Count the digits after the decimal point of a plain decimal string. */
    private static function scale(string $value): int
    {
        $point = strpos($value, '.');

        return $point === false ? 0 : strlen($value) - $point - 1;
    }
}
