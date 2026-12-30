<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffcc28">
    <title>{{ $shop['business_name'] }}: order online</title>
    <meta name="description" content="Pizza, burgers, rolls, shawarma and deals from {{ $shop['business_name'] }}, {{ $shop['business_address'] }}. Order online and pay cash on delivery.">
    @if ($private ?? false)<meta name="robots" content="noindex">@endif
    <link rel="icon" href="/icon-192.png">
    @vite('resources/js/shop.js')
</head>
<body>
    <div id="shop"></div>
    <noscript>To order without JavaScript, call {{ $shop['business_phone'] }}.</noscript>
</body>
</html>
