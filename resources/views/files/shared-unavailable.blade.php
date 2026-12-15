<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $message }} · Airmius</title>
    <style>
        body { margin: 0; background: #07111b; color: #eef6ff; font: 1rem/1.5 system-ui, sans-serif; }
        main { margin: 12vh auto; max-width: 32rem; padding: 1.5rem; overflow-wrap: anywhere; }
        strong { color: #60a5fa; }
        h1 { font-size: 1.5rem; }
    </style>
</head>
<body>
<main>
    <strong>Airmius</strong>
    <h1>{{ $message }}</h1>
    <p>{{ __('file_manager.link_request') }}</p>
</main>
</body>
</html>
