# Theme Infrastructure

`BladeThemeViewResolver` provides the concrete view lookup, validates view names, resolves the configured active theme,
and falls back to `main` when a child theme does not provide a requested view.
