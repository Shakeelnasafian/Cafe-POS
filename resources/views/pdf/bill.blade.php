@php($money = fn ($v) => number_format($v, fmod((float) $v, 1) ? 2 : 0))
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: {{ $roll ? '8pt 6pt' : '28pt' }}; }
    body { font-family: DejaVu Sans, sans-serif; font-size: {{ $narrow ? 7.5 : ($roll ? 8.5 : 9.5) }}pt; color: #000; margin: 0; }
    .center { text-align: center; }
    .muted { font-size: .9em; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 2pt 0; vertical-align: top; text-align: left; }
    .num { text-align: right; white-space: nowrap; padding-left: 8pt; }
    .rule { border-top: 1px dashed #000; margin: 5pt 0; }
    .total td { font-size: 1.3em; font-weight: bold; }
</style>
</head>
<body>
<div class="center">
    <img src="{{ public_path('logo-bill.png') }}" style="width: {{ $narrow ? 75 : 100 }}pt" alt="{{ $shop['business_name'] }}">
    @if ($shop['business_address'])<div>{{ $shop['business_address'] }}</div>@endif
    @if ($shop['business_phone'])<div>{{ $shop['business_phone'] }}</div>@endif
</div>
<div class="rule"></div>
<div><strong>{{ $sale->invoice_no }}</strong>@if ($sale->offline_ref) (bill {{ $sale->offline_ref }})@endif</div>
<div>{{ $sale->sold_at->format('d M Y, g:i a') }}</div>
<div>Cashier: {{ $sale->cashier->name }}</div>
@if ($sale->customer_name || $sale->customer_phone)<div>Customer: {{ trim($sale->customer_name.' '.$sale->customer_phone) }}</div>@endif
@if ($sale->customer_address)<div>{{ $sale->customer_address }}</div>@endif
@if ($sale->status === 'cancelled')<div class="center"><strong>CANCELLED</strong></div>@endif
<div class="rule"></div>
<table>
    <tr><th>Item</th><th class="num">Qty</th><th class="num">Rs</th></tr>
    @foreach ($sale->items as $item)
        <tr>
            <td>{{ $item->name }}
                @foreach ($item->extras ?? [] as $e)<div class="muted">+ {{ $e['quantity'] > 1 ? $e['quantity'].' x ' : '' }}{{ $e['name'] }}</div>@endforeach
                @foreach ($item->contents ?? [] as $c)<div class="muted">{{ $c['quantity'] }} x {{ $c['name'] }}</div>@endforeach
            </td>
            <td class="num">{{ $item->quantity }}</td>
            <td class="num">{{ $money($item->line_total) }}</td>
        </tr>
    @endforeach
</table>
<div class="rule"></div>
<table>
    @if ($sale->discount_amount > 0 || $sale->delivery_charge > 0)
        <tr><td>Subtotal</td><td class="num">{{ $money($sale->subtotal) }}</td></tr>
        @if ($sale->discount_amount > 0)<tr><td>Discount</td><td class="num">-{{ $money($sale->discount_amount) }}</td></tr>@endif
    @endif
    @if ($sale->delivery_charge > 0)<tr><td>Delivery</td><td class="num">{{ $money($sale->delivery_charge) }}</td></tr>@endif
    <tr class="total"><td>Total</td><td class="num">Rs {{ $money($sale->total) }}</td></tr>
    @if ($sale->status === 'pending')<tr><td>To collect in cash</td><td class="num">{{ $money($sale->total) }}</td></tr>
    @else<tr><td>Paid ({{ ucfirst($sale->payment_method) }})</td><td class="num">{{ $money($sale->amount_received) }}</td></tr>@endif
    @if ($sale->change_due > 0)<tr><td>Change</td><td class="num">{{ $money($sale->change_due) }}</td></tr>@endif
</table>
<div class="rule"></div>
<div class="center">{{ $shop['bill_footer'] }}</div>
</body>
</html>
