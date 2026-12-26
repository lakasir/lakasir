import defaultTheme from 'tailwindcss/defaultTheme'
import forms from '@tailwindcss/forms'
import typography from '@tailwindcss/typography'

/**
 * Tailwind for the mobile app bundle (resources/css/mobile.css) only. Kept apart from
 * tailwind.config.js so the Filament theme build is not touched. Same POS v2 tokens.
 */
const gray = (step) => `rgba(var(--gray-${step}), <alpha-value>)`

/**
 * POS v2 colours are hex custom properties (pos.css); color-mix lets opacity modifiers
 * (bg-pos-danger/10) work on them in this bundle only.
 */
const pos = (name) => `color-mix(in srgb, var(--pos-${name}) calc(<alpha-value> * 100%), transparent)`

/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: [
    './resources/views/components/layouts/mobile.blade.php',
    './resources/views/components/layouts/mobile-guest.blade.php',
    './resources/views/components/ui/**/*.blade.php',
    './resources/views/livewire/app/**/*.blade.php',
    './resources/views/livewire/onboard.blade.php',
    './app/Livewire/App/**/*.php',
    './resources/views/mobile/**/*.blade.php',
    './resources/js/mobile.js',
    './resources/js/mobile/**/*.js',
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Figtree', ...defaultTheme.fontFamily.sans],
      },
      colors: {
        gray: Object.fromEntries([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((s) => [s, gray(s)])),
        pos: {
          primary: pos('primary'),
          'primary-soft': pos('primary-soft'),
          text: pos('text'),
          muted: pos('text-muted'),
          fill: pos('input-fill'),
          'input-border': pos('input-border'),
          border: pos('border'),
          surface: pos('surface'),
          page: pos('page'),
          danger: pos('danger'),
          success: pos('success'),
          warning: pos('warning'),
        },
      },
      screens: {
        pos: '840px',
      },
      spacing: {
        'safe-top': 'env(safe-area-inset-top)',
        'safe-bottom': 'env(safe-area-inset-bottom)',
      },
    },
  },
  plugins: [forms, typography],
}
