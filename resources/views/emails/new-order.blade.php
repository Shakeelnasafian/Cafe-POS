@php($rs = fn ($n) => 'Rs '.number_format($n, floor($n) == $n ? 0 : 2))
<!doctype html>
<html lang="en">
<body style="margin:0;padding:16px;background:#f4f4ef;font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#1d2a21">
<div style="max-width:520px;margin:0 auto;padding:20px;background:#fff;border-radius:12px">
    <h1 style="margin:0;font-size:22px">New order {{ $order->number() }}</h1>
    <p style="margin:0 0 16px;color:#5c675f">{{ $order->created_at->format('j M, g:i a') }}, {{ $order->type }}</p>
    <p style="margin:0 0 16px">
        <strong>{{ $order->customer_name }}</strong>, <a href="tel:{{ $order->customer_phone }}">{{ $order->customer_phone }}</a>
        @if ($order->type === 'delivery')
            <br>{{ $order->address }}<br>{{ $order->area }}
            @if ($order->lat !== null)
                <br><a href="https://www.google.com/maps/dir/?api=1&destination={{ $order->lat }},{{ $order->lng }}">Open the map</a>
            @endif
        @endif
    </p>
    @if ($order->note)
        <p style="margin:0 0 16px;padding:10px;background:#fff4cc;border-radius:8px"><strong>Note:</strong> {{ $order->note }}</p>
    @endif
    <table width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #ddd">
        @foreach ($order->items as $item)
            <tr>
                <td style="padding:6px 0">{{ $item['quantity'] }}x {{ $item['name'] }}
                    @foreach ($item['contents'] ?? [] as $part)
                        <br><small>{{ $part['quantity'] }} {{ $part['name'] }}</small>
                    @endforeach
                    @foreach ($item['extras'] ?? [] as $extra)
                        <br><small>+ {{ $extra['quantity'] > 1 ? $extra['quantity'].' x ' : '' }}{{ $extra['name'] }}</small>
                    @endforeach
                </td>
                <td align="right" valign="top" style="padding:6px 0;white-space:nowrap">{{ $rs($item['line_total']) }}</td>
            </tr>
        @endforeach
        @if ($order->type === 'delivery')
            <tr><td style="padding:6px 0;border-top:1px solid #ddd">Delivery</td><td align="right" style="border-top:1px solid #ddd">{{ $order->delivery_charge ? $rs($order->delivery_charge) : 'Free' }}</td></tr>
        @endif
        <tr><td style="font-size:20px"><strong>Total, cash</strong></td><td align="right" style="font-size:20px;white-space:nowrap"><strong>{{ $rs($order->total) }}</strong></td></tr>
    </table>
    <p style="margin:20px 0 0"><a href="{{ url('/staff/orders') }}" style="display:inline-block;padding:12px 20px;background:#14532d;color:#fff;border-radius:8px;text-decoration:none;font-weight:bold">Answer this order</a></p>
</div>
</body>
</html>
