---
name: filament-panel-follows-gray-ramp-not-css-selectors
description: Filament v3 resolves every neutral through `--gray-*` CSS vars, so retheming the panel means overriding that ramp once, not restyling `fi-*` selectors per component.
type: decision
---

# Filament v3 neutrals come from `--gray-*`, not from `fi-*` selectors

`Filament\Support\Assets\AssetManager::renderStyles()` emits `--gray-50` …
`--gray-950` on `:root` from `FilamentColor::getColors()`, and the panel's
Tailwind preset maps `colors.gray.*` to `rgba(var(--gray-N), <alpha-value>)`.
Body, sidebar, tables, forms, borders and badges all read those variables, so
one `:root` override restyles the whole panel.

## Why

Restyling `.fi-ta-row`, `.fi-sidebar-nav` etc. by hand duplicates what the
ramp already reaches, drifts as Filament emits new markup, and made the old
`theme.css` stale (it targeted `fi-sidebar-item-active`, which v3 keeps only as
a deprecated alias of `fi-active`).

## How to apply

- Panel look = `--gray-*` override in `resources/css/filament/tenant/theme.css`.
  Keep `fi-*` rules for what the ramp cannot do: radius, shadow, density.
- `->font('Figtree', provider: LocalFontProvider::class)` because the CSS
  `@import '@fontsource/figtree/...'` already ships the face; the default
  `BunnyFontProvider` would add a second, CDN-hosted copy of it.
- Public pages get the same values from `resources/css/app.css` (separate Vite
  bundle, so the tokens are duplicated by necessity — keep them in sync).
- Guard: `tests/Feature/Filament/TenantPanelThemeTest.php` asserts primary and
  font family, so an API change in a Filament upgrade fails loudly.

## Related

- [[php-artisan-here-is-a-lerd-wrapper]]
