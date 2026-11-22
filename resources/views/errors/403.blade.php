<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 · {{ __('Access denied') }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 1.5rem;
            box-sizing: border-box;
            place-items: center;
            background: #1a202c;
            color: #e2e8f0;
            font: 1rem/1.6 system-ui, sans-serif;
        }
        main { max-width: 34rem; }
        h1 { margin: 0 0 .75rem; font-size: 1.5rem; }
        p { margin: 0 0 1.25rem; }
        a { color: #fcd34d; text-underline-offset: .2em; }
        a:focus-visible { outline: 2px solid currentColor; outline-offset: 4px; }
    </style>
</head>
<body>
<main>
    <h1>403 · {{ __('Access denied') }}</h1>
    @php($reason = $description ?? (isset($exception) ? $exception->getMessage() : ''))
    <p>{{ filled($reason) ? __($reason) : __('You do not have access to this page.') }}</p>
    <a href="{{ public_route('home') }}">{{ __('Go to the homepage') }}</a>
</main>
</body>
</html>
