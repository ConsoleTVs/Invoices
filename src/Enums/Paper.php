<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Enums;

/**
 * Common paper sizes, backed by the names dompdf understands.
 *
 * This is a convenience, not a closed list: [\ConsoleTVs\Invoices\Invoice::paper()]
 * and the `paper` config key also accept any other dompdf paper name as a plain
 * string, or a `[0, 0, width, height]` array in points for a custom size.
 *
 * Example:
 *
 *     Invoice::make()->paper(Paper::A4);
 */
enum Paper: string
{
    case A3 = 'a3';
    case A4 = 'a4';
    case A5 = 'a5';
    case Letter = 'letter';
    case Legal = 'legal';
    case Tabloid = 'tabloid';
    case Executive = 'executive';
}
