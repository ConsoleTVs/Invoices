<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <title>{{ $invoice->name }}</title>
        <style>
            * {
                -webkit-box-sizing: border-box;
                -moz-box-sizing: border-box;
                box-sizing: border-box;
            }

            h1,h2,h3,h4,h5,h6,p,span,div { 
                font-family: DejaVu Sans; 
                font-size:10px;
                font-weight: normal;
            }

            th,td { 
                font-family: DejaVu Sans; 
                font-size:10px;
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

            thead  {
                text-align: left;
                display: table-header-group;
                vertical-align: middle;
            }

            th, td  {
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
        <header>
            <div style="position:absolute; left:0pt; width:250pt;">
                @if($invoice->logo)
                    <img class="img-rounded" height="{{ $invoice->logoHeight }}" src="{{ $invoice->resolveImageUrl($invoice->logo) }}">
                @endif
            </div>
            <div style="margin-left:300pt;">
                <b>Date: </b> {{ $invoice->formatDate($invoice->date) }}<br />
                @if ($invoice->dueDate)
                    <b>Due date: </b>{{ $invoice->formatDate($invoice->dueDate) }}<br />
                @endif
                @if ($invoice->number)
                    <b>Invoice #: </b> {{ $invoice->number }}
                @endif
                <br />
            </div>
            <br />
            <h2>{{ $invoice->name }} {{ $invoice->number ? '#' . $invoice->number : '' }}</h2>
        </header>
        <main>
            <div style="clear:both; position:relative;">
                <div style="position:absolute; left:0pt; width:250pt;">
                    <h4>Business Details:</h4>
                    <div class="panel panel-default">
                        <div class="panel-body">
                            @if($invoice->business->isEmpty())
                                <i>No business details</i><br />
                            @endif
                            @foreach($invoice->business->lines() as $line)
                                {{ $line }}<br />
                            @endforeach
                        </div>
                    </div>
                </div>
                <div style="margin-left: 300pt;">
                    <h4>Customer Details:</h4>
                    <div class="panel panel-default">
                        <div class="panel-body">
                            @if($invoice->customer->isEmpty())
                                <i>No customer details</i><br />
                            @endif
                            @foreach($invoice->customer->lines() as $line)
                                {{ $line }}<br />
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <h4>Items:</h4>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>#</th>
                        @if($invoice->shouldDisplayImageColumn())
                            <th>Image</th>
                        @endif
                        @if($invoice->shouldDisplayIdColumn())
                            <th>ID</th>
                        @endif
                        <th>Item Name</th>
                        <th>Price</th>
                        <th>Quantity</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->items as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            @if($invoice->shouldDisplayImageColumn())
                                <td>@if($item->imageUrl) <img src="{{ $invoice->resolveImageUrl($item->imageUrl) }}" />@endif</td>
                            @endif
                            @if($invoice->shouldDisplayIdColumn())
                                <td>{{ $item->id }}</td>
                            @endif
                            <td>{{ $item->name }}@if($item->description)<br />{{ $item->description }}@endif</td>
                            <td>{{ $invoice->format($item->price) }} {{ $invoice->currencySymbol }}</td>
                            <td>{{ $item->quantity }}</td>
                            <td>{{ $invoice->format($invoice->lineTotal($item)) }} {{ $invoice->currencySymbol }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="clear:both; position:relative;">
                @if($invoice->notes)
                    <div style="position:absolute; left:0pt; width:250pt;">
                        <h4>Notes:</h4>
                        <div class="panel panel-default">
                            <div class="panel-body">
                                {{ $invoice->notes }}
                            </div>
                        </div>
                    </div>
                @endif
                <div style="margin-left: 300pt;">
                    <h4>Total:</h4>
                    <table class="table table-bordered">
                        <tbody>
                            <tr>
                                <td><b>Subtotal</b></td>
                                <td>{{ $invoice->formattedSubtotal() }} {{ $invoice->currencySymbol }}</td>
                            </tr>
                            @foreach($invoice->taxRates as $taxRate)
                                <tr>
                                    <td>
                                        <b>
                                            {{ $taxRate->name.' '.($taxRate->type === \ConsoleTVs\Invoices\Enums\TaxType::Percentage ? '(' . $taxRate->rate . '%)' : '') }}
                                        </b>
                                    </td>
                                    <td>{{ $invoice->format($invoice->tax($taxRate)) }} {{ $invoice->currencySymbol }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td><b>TOTAL</b></td>
                                <td><b>{{ $invoice->formattedTotal() }} {{ $invoice->currencySymbol }}</b></td>
                            </tr>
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
