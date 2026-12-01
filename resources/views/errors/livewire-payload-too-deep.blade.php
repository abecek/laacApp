<!DOCTYPE html>
<html lang="{{ config('public-localization.definitions.'.app()->getLocale().'.html_language', str_replace('_', '-', app()->getLocale())) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Content is nested too deeply') }}</title>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        document.documentElement.classList.toggle(
            'dark',
            window.parent.document.documentElement.classList.contains('dark'),
        );
    </script>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        :root {
            color-scheme: light;
            --page-background: #f4f4f5;
            --card-background: #ffffff;
            --card-border: #e4e4e7;
            --heading-color: #18181b;
            --text-color: #52525b;
            --button-background: #f59e0b;
            --button-background-hover: #d97706;
            --button-color: #18181b;
            --shadow-color: rgb(0 0 0 / .1);
        }
        :root.dark {
            color-scheme: dark;
            --page-background: #17161a;
            --card-background: #242328;
            --card-border: #3f3f46;
            --heading-color: #fafafa;
            --text-color: #d4d4d8;
            --button-background: #f59e0b;
            --button-background-hover: #fbbf24;
            --button-color: #18181b;
            --shadow-color: rgb(0 0 0 / .3);
        }
        * { box-sizing: border-box; }
        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 2rem;
            place-items: center;
            background: var(--page-background);
            color: var(--text-color);
            font: 16px/1.6 ui-sans-serif, system-ui, sans-serif;
        }
        main {
            width: min(100%, 42rem);
            padding: 2rem;
            border: 1px solid var(--card-border);
            border-radius: .75rem;
            background: var(--card-background);
            box-shadow: 0 20px 25px -5px var(--shadow-color), 0 8px 10px -6px var(--shadow-color);
        }
        h1 { margin: 0 0 .75rem; color: var(--heading-color); font-size: 1.5rem; line-height: 2rem; }
        p { margin: .5rem 0 0; }
        button {
            margin-top: 1.5rem;
            padding: .625rem 1rem;
            border: 0;
            border-radius: .5rem;
            background: var(--button-background);
            color: var(--button-color);
            cursor: pointer;
            font: inherit;
            font-weight: 600;
        }
        button:hover { background: var(--button-background-hover); }
        button:focus-visible { outline: 2px solid var(--button-background); outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <h1>{{ __('Content is nested too deeply') }}</h1>
    <p>{{ __('Simplify nested lists or quotes, then try again. Your saved content was not changed.') }}</p>
    <button id="close-livewire-error" type="button">{{ __('Close') }}</button>
</main>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    document.getElementById('close-livewire-error')?.addEventListener('click', () => {
        const modal = window.parent.document.getElementById('livewire-error');

        if (typeof modal?.close === 'function') {
            modal.close();
        }
    });
</script>
</body>
</html>
