<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status }} · {{ $heading }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        :root {
            --status-page-background: #1a202c;
            --status-page-text: #e2e8f0;
            --status-page-link: #fcd34d;
        }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 1.5rem;
            box-sizing: border-box;
            place-items: center;
            background: var(--status-page-background);
            color: var(--status-page-text);
            font: 1rem/1.6 system-ui, sans-serif;
        }
        main { max-width: 34rem; }
        h1 { margin: 0 0 .75rem; font-size: 1.5rem; }
        p { margin: 0 0 1.25rem; }
        a { color: var(--status-page-link); text-underline-offset: .2em; }
        a:focus-visible { outline: 2px solid currentColor; outline-offset: 4px; }
    </style>
</head>
<body>
<main>
    <h1>{{ $status }} · {{ $heading }}</h1>
    @isset($descriptionText)
        <p>{{ $descriptionText }}</p>
    @endisset
    <a href="{{ public_route('home') }}">{{ __('Go to the homepage') }}</a>
</main>
</body>
</html>
