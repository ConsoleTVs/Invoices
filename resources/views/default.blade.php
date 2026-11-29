@php
    use ConsoleTVs\Invoices\Enums\Direction;
    use ConsoleTVs\Invoices\Enums\DocumentType;
    use ConsoleTVs\Invoices\Enums\TaxType;
    use ConsoleTVs\Invoices\Support\Money;

    // dompdf ignores `direction: rtl` on tables and does not align text to the right, so right to left
    // documents are mirrored here: every side and every column order is derived from `$start` / `$end`.
    $rtl = $invoice->resolvedDirection() === Direction::Rtl;
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $label = fn (string $key): string => __('invoices::invoice.'.$key);
    $percent = fn (TaxType $type, string $rate): string => $type === TaxType::Percentage ? ' ('.$rate.'%)' : '';

    $columns = [['head' => '#', 'cell' => fn ($item, int $number): string => (string) $number]];
    if ($invoice->shouldDisplayImageColumn()) {
        $columns[] = ['head' => $label('image'), 'cell' => fn ($item): string => $item->imageUrl ? '<img src="'.e($invoice->resolveImageUrl($item->imageUrl)).'" />' : ''];
    }
    if ($invoice->shouldDisplayIdColumn()) {
        $columns[] = ['head' => $label('id'), 'cell' => fn ($item): string => e($item->id)];
    }
    $columns[] = ['head' => $label('item'), 'cell' => fn ($item): string => e($item->name).($item->description ? '<br />'.e($item->description) : '')];
    $columns[] = ['head' => $label('price'), 'cell' => fn ($item): string => e($invoice->money($item->price))];
    $columns[] = ['head' => $label('quantity'), 'cell' => fn ($item): string => e($item->quantity)];
    $columns[] = ['head' => $label('line_total'), 'cell' => fn ($item): string => e($invoice->money($invoice->lineTotal($item)))];
    if ($rtl) {
        $columns = array_reverse($columns);
    }

    // The totals block, top to bottom, in the order the total is calculated: every row is an amount that
    // is added (or, for discounts, subtracted) to the one above, so the printed numbers add up.
    $rows = [['label' => $label('subtotal'), 'amount' => $invoice->money($invoice->subtotal())]];
    foreach ($invoice->discounts as $discount) {
        $rows[] = ['label' => $discount->name.$percent($discount->type, $discount->value), 'amount' => $invoice->money(Money::negate($invoice->discountAmount($discount)))];
    }
    foreach ($invoice->fees as $fee) {
        if ($fee->taxable) {
            $rows[] = ['label' => $fee->name, 'amount' => $invoice->money($invoice->feeAmount($fee))];
        }
    }
    if ($invoice->discounts !== [] || array_any($invoice->fees, fn ($fee): bool => $fee->taxable)) {
        $rows[] = ['label' => $label('tax_base'), 'amount' => $invoice->money($invoice->taxBase())];
    }
    foreach ($invoice->taxRates as $taxRate) {
        $rows[] = ['label' => trim($taxRate->name.$percent($taxRate->type, $taxRate->rate)), 'amount' => $invoice->money($invoice->tax($taxRate))];
    }
    foreach ($invoice->fees as $fee) {
        if (!$fee->taxable) {
            $rows[] = ['label' => $fee->name, 'amount' => $invoice->money($invoice->feeAmount($fee))];
        }
    }
    $rows[] = ['label' => mb_strtoupper($label('total')), 'amount' => $invoice->money($invoice->total()), 'strong' => true];

    $stamp = $invoice->stampText();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $invoice->resolvedLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <title>{{ $invoice->heading() }}</title>
        <style>
            * {
                -webkit-box-sizing: border-box;
                -moz-box-sizing: border-box;
                box-sizing: border-box;
            }

            body,h1,h2,h3,h4,h5,h6,p,span,div,th,td {
                font-family: '{{ $invoice->font }}';
                font-size: 10px;
                font-weight: normal;
                text-align: {{ $start }};
            }

            .panel {
                margin-bottom: 20px;
                background-color: #fff;
                border: 1px solid transparent;
                border-radius: 4px;
                -webkit-box-shadow: 0 1px 1px rgba(0,0,0,.05);
                box-shadow: 0 1px 1px rgba(0,0,0,.05);
            }

            .panel-default {
                border-color: #ddd;
            }

            .panel-body {
                padding: 15px;
            }

            table {
                width: 100%;
                max-width: 100%;
                margin-bottom: 0px;
                border-spacing: 0;
                border-collapse: collapse;
                background-color: transparent;
            }

            thead {
                display: table-header-group;
                vertical-align: middle;
            }

            th, td {
                border: 1px solid #ddd;
                padding: 6px;
            }

            .well {
                min-height: 20px;
                padding: 19px;
                margin-bottom: 20px;
                background-color: #f5f5f5;
                border: 1px solid #e3e3e3;
                border-radius: 4px;
                -webkit-box-shadow: inset 0 1px 1px rgba(0,0,0,.05);
                box-shadow: inset 0 1px 1px rgba(0,0,0,.05);
            }

            .column-first {
                position: absolute;
                {{ $start }}: 0pt;
                width: 250pt;
            }

            .column-second {
                margin-{{ $start }}: 300pt;
            }

            @if($stamp)
            .stamp {
                position: fixed;
                top: 38%;
                {{ $start }}: 0;
                width: 100%;
                text-align: center;
                font-size: {{ min(110, intdiv(880, max(1, mb_strlen($stamp)))) }}px;
                font-weight: bold;
                color: #c0392b;
                opacity: .18;
                transform: rotate(-30deg);
            }
            @endif
        </style>
        @if($invoice->duplicateHeader)
            <style>
                @page { margin-top: 140px;}
                header {
                    top: -100px;
                    position: fixed;
                }
            </style>
        @endif
    </head>
    <body>
        @if($stamp)
            <div class="stamp">{{ $stamp }}</div>
        @endif
        <header>
            <div class="column-first">
                @if($invoice->logo)
                    <img class="img-rounded" height="{{ $invoice->logoHeight }}" src="{{ $invoice->resolveImageUrl($invoice->logo) }}">
                @endif
            </div>
            <div class="column-second">
                <b>{{ $invoice->type->dateLabel() }}:</b> {{ $invoice->formatDate($invoice->date) }}<br />
                @if ($invoice->dueDate && $invoice->type !== DocumentType::Receipt)
                    <b>{{ $invoice->type->dueDateLabel() }}:</b> {{ $invoice->formatDate($invoice->dueDate) }}<br />
                @endif
                @if ($invoice->number)
                    <b>{{ $label('number') }}:</b> {{ $invoice->number }}
                @endif
                <br />
            </div>
            <br />
            <h2>{{ $invoice->heading() }} {{ $invoice->number ? '#' . $invoice->number : '' }}</h2>
        </header>
        <main>
            <div style="clear:both; position:relative;">
                <div class="column-first">
                    <h4>{{ $label('business_details') }}</h4>
                    <div class="panel panel-default">
                        <div class="panel-body">
                            @if($invoice->business->isEmpty())
                                <i>{{ $label('no_business_details') }}</i><br />
                            @endif
                            @foreach($invoice->business->lines($label('id')) as $line)
                                {{ $line }}<br />
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="column-second">
                    <h4>{{ $label('customer_details') }}</h4>
                    <div class="panel panel-default">
                        <div class="panel-body">
                            @if($invoice->customer->isEmpty())
                                <i>{{ $label('no_customer_details') }}</i><br />
                            @endif
                            @foreach($invoice->customer->lines($label('id')) as $line)
                                {{ $line }}<br />
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <h4>{{ $label('items') }}</h4>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        @foreach($columns as $column)
                            <th>{{ $column['head'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->items as $item)
                        <tr>
                            @foreach($columns as $column)
                                <td>{!! $column['cell']($item, $loop->parent->iteration) !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="clear:both; position:relative;">
                @if($invoice->notes)
                    <div class="column-first">
                        <h4>{{ $label('notes') }}</h4>
                        <div class="panel panel-default">
                            <div class="panel-body">
                                {{ $invoice->notes }}
                            </div>
                        </div>
                    </div>
                @endif
                <div class="column-second">
                    <h4>{{ $label('totals') }}</h4>
                    <table class="table table-bordered">
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    @foreach($rtl ? ['amount', 'label'] : ['label', 'amount'] as $cell)
                                        <td>
                                            @if($cell === 'label' || ($row['strong'] ?? false))
                                                <b>{{ $row[$cell] }}</b>
                                            @else
                                                {{ $row[$cell] }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($invoice->footnote)
                <br /><br />
                <div class="well">
                    {{ $invoice->footnote }}
                </div>
            @endif
        </main>
    </body>
</html>
