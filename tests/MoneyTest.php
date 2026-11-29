<?php

declare(strict_types=1);

// Covers the string based decimal math: parsing, half-up rounding and formatting.

use ConsoleTVs\Invoices\Exceptions\InvalidNumber;
use ConsoleTVs\Invoices\Support\Money;

it('parses ints, floats and decimal strings to plain decimal strings', function (mixed $input, string $expected) {
    expect(Money::parse($input, 'price'))->toBe($expected);
})->with([
    'int' => [10, '10'],
    'negative int' => [-3, '-3'],
    'float' => [10.25, '10.25'],
    'float noise' => [0.1 + 0.2, '0.3'],
    'scientific float' => [1.0E-5, '0.00001'],
    'string' => ['8333.325', '8333.325'],
    'plus sign' => ['+5', '5'],
    'leading dot' => ['.5', '0.5'],
    'negative leading dot' => ['-.5', '-0.5'],
    'padded' => [' 7.10 ', '7.10'],
    'exponent string' => ['1e3', '1000'],
    'beyond float precision' => ['12345678901234567890.123456789', '12345678901234567890.123456789'],
]);

it('rejects values that are not plain numbers', function (mixed $input) {
    Money::parse($input, 'price');
})->with([
    'thousands separator' => '8,333.325',
    'words' => 'two',
    'empty' => '',
    'null' => null,
    'array' => [[1]],
    'bool' => true,
    'nan' => NAN,
    'inf' => INF,
    'trailing newline' => "1\nx",
])->throws(InvalidNumber::class);

it('rounds half-up, away from zero', function (string $value, int $decimals, string $expected) {
    expect(Money::round($value, $decimals))->toBe($expected);
})->with([
    ['1.005', 2, '1.01'],
    ['1.004999', 2, '1.00'],
    ['-0.125', 2, '-0.13'],
    ['-0.124', 2, '-0.12'],
    ['0.5', 0, '1'],
    ['-0.5', 0, '-1'],
    ['2.5', 0, '3'],
    ['0', 2, '0.00'],
    ['-0.001', 2, '0.00'],
    ['0.000000000000000000005', 20, '0.00000000000000000001'],
]);

it('multiplies and takes percentages exactly', function () {
    expect(Money::multiply('0.335', '3'))->toBe('1.005')
        ->and(Money::multiply('12345678901234567890.12', '3'))->toBe('37037036703703703670.36')
        ->and(Money::percentage('4.36', '21'))->toBe('0.9156')
        ->and(Money::percentage('100', '0'))->toBe('0.00');
});

it('formats from the decimal string without float precision loss', function (string $value, int $decimals, string $expected) {
    expect(Money::format($value, $decimals))->toBe($expected);
})->with([
    ['0', 2, '0.00'],
    ['1234567.891', 2, '1,234,567.89'],
    ['-1234.5', 2, '-1,234.50'],
    ['-0.001', 2, '0.00'],
    ['999.995', 2, '1,000.00'],
    ['12345678901234567890.125', 2, '12,345,678,901,234,567,890.13'],
    ['12345678901234567890', 0, '12,345,678,901,234,567,890'],
    ['0.1234567', 6, '0.123457'],
    ['100', 0, '100'],
    ['1000', 0, '1,000'],
]);

it('subtracts and negates amounts without producing negative zero', function () {
    expect(Money::subtract('10.00', '3.33', 2))->toBe('6.67')
        ->and(Money::subtract('1.00', '2.50', 2))->toBe('-1.50')
        ->and(Money::negate('5.00'))->toBe('-5.00')
        ->and(Money::negate('-5.00'))->toBe('5.00')
        ->and(Money::negate('0.00'))->toBe('0.00')
        ->and(Money::negate('0'))->toBe('0');
});

it('knows which amounts survive a float', function () {
    expect(Money::fitsFloat('123456789012.345'))->toBeTrue()      // 15 digits
        ->and(Money::fitsFloat('-0.000000000000001'))->toBeTrue()   // leading zeros do not count
        ->and(Money::fitsFloat('1234567890123.456'))->toBeFalse()   // 16 digits
        ->and(Money::fitsFloat('12345678901234567890'))->toBeFalse();
});
