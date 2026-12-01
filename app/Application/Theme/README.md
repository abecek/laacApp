# Theme Application

`ResolveThemeView` exposes the active theme and resolves public pages, layouts, partials and pagination through the
domain resolver contract. The active theme comes from the effective configuration, including database overrides saved
through System Settings. Blade includes use `public_theme_view()` to resolve theme-relative names.
