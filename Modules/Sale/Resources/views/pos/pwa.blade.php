<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Jade POS">
    <title>Jade POS</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    @vite(['resources/css/pos.css', 'resources/js/pos/main.js'])
</head>
<body class="bg-stone-50">
    <div id="pos-app" data-testid="pos-app" data-pos-theme="daylight" data-pos-density="comfy" data-pos-submit-safety="standard" class="h-[100dvh] overflow-hidden flex flex-col bg-stone-50 text-stone-900 select-none">
        <div class="flex-1 flex items-center justify-center text-sm text-stone-500">Loading Jade POS…</div>
    </div>
    <script id="pos-bootstrap" type="application/json">{!! json_encode(normalize_utf8_value($posConfig), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
</body>
</html>
