@php($shop = App\Models\Setting::values())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Page not found | {{ $shop['business_name'] }}</title>
    <link rel="icon" href="/icon-192.png">
    <style>
        body { margin: 0; font: 1.0625rem/1.5 system-ui, sans-serif; color: #2b2728; background: #fff; text-align: center; }
        header { background: #ffcc28; padding: .75rem; }
        header img { height: 4rem; width: auto; display: block; margin: 0 auto; }
        main { max-width: 26rem; margin: 0 auto; padding: 2.5rem 1rem; }
        h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 .5rem; }
        .button { display: block; margin: 1.5rem 0; padding: .9rem; border-radius: .5rem; background: #c22f28; color: #fff; font-weight: 700; text-decoration: none; }
        .phone { color: inherit; font-weight: 600; white-space: nowrap; display: inline-block; padding: .6rem; }
    </style>
</head>
<body>
    <header><a href="/"><img src="/logo.svg" width="500" height="300" alt="{{ $shop['business_name'] }}"></a></header>
    <main>
        <h1>We could not find this page</h1>
        <p>The address may be mistyped, or the page was moved.</p>
        <a class="button" href="/">Back to the menu</a>
        @if ($shop['business_phone'])
            <p>Or call us:<br>@foreach (array_filter(array_map('trim', explode(',', $shop['business_phone']))) as $phone)<a class="phone" href="tel:{{ preg_replace('/\s/', '', $phone) }}">{{ $phone }}</a>@endforeach</p>
        @endif
    </main>
</body>
</html>
