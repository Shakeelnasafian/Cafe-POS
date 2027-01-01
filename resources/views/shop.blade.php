<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffcc28">
    <title>{{ $shop['business_name'] }}: order online</title>
    <meta name="description" content="Pizza, burgers, rolls, shawarma and deals from {{ $shop['business_name'] }}, {{ $shop['business_address'] }}. Order online and pay cash on delivery.">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $shop['business_name'] }}">
    <meta property="og:title" content="{{ $shop['business_name'] }}: order online">
    <meta property="og:description" content="Pizza, burgers, rolls, shawarma and deals. Delivery or pickup, pay in cash.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ url('/share.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    @if ($private ?? false)<meta name="robots" content="noindex">@endif
    <link rel="icon" href="/icon-192.png">
    @vite('resources/js/shop.js')
</head>
<body>
    <div id="shop"><div style="background:#ffcc28;padding:.5rem .75rem"><img src="/logo.svg" width="500" height="300" alt="{{ $shop['business_name'] }}" style="height:2.75rem;width:auto"></div></div>
    <noscript>
        <p>To order without JavaScript, call {{ $shop['business_phone'] }}.</p>
        <ul>
            @foreach ($menu['deals'] as $deal)<li>{{ $deal['name'] }}: Rs {{ number_format($deal['price']) }}</li>@endforeach
            @foreach ($menu['products'] as $product)<li>{{ $product['name'] }}: @foreach ($product['variants'] as $v){{ $v['name'] }} Rs {{ number_format($v['price']) }}{{ $loop->last ? '' : ', ' }}@endforeach</li>@endforeach
        </ul>
    </noscript>
    <script type="application/json" id="shop-data">{!! json_encode($menu, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
</body>
</html>
