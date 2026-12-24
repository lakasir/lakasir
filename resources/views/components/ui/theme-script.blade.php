{{--
  Colour scheme for /app, placed in the <head> of every mobile layout before the stylesheet so the first paint
  already has the right theme. Same localStorage key and values as the Filament panel ('theme': light | dark | system,
  missing = system), so /app and /member share the choice. Toggles .dark on <html>, color-scheme and the
  theme-color meta; re-applied on livewire:navigated and when the system scheme changes.
  window.appTheme: get() -> mode, set(mode) (stores, applies, dispatches window event app-theme {mode}), apply().
--}}
<meta name="theme-color" content="#ff6600" data-app-theme-color>
<script>
  (() => {
    const colors = { light: '#ff6600', dark: '#1e1b18' };
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const read = () => {
      try {
        const mode = localStorage.getItem('theme');
        return mode === 'light' || mode === 'dark' ? mode : 'system';
      } catch (e) {
        return 'system';
      }
    };
    const apply = () => {
      const mode = read();
      const dark = mode === 'dark' || (mode === 'system' && media.matches);
      const root = document.documentElement;
      root.classList.toggle('dark', dark);
      root.style.colorScheme = dark ? 'dark' : 'light';
      document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => meta.setAttribute('content', dark ? colors.dark : colors.light));
    };

    window.appTheme = {
      get: read,
      apply,
      set(mode) {
        const value = mode === 'light' || mode === 'dark' ? mode : 'system';
        try {
          localStorage.setItem('theme', value);
        } catch (e) {}
        apply();
        window.dispatchEvent(new CustomEvent('app-theme', { detail: { mode: value } }));
      },
    };

    apply();

    if (!window.__appThemeBound) {
      window.__appThemeBound = true;
      media.addEventListener('change', () => window.appTheme.apply());
      document.addEventListener('livewire:navigated', () => window.appTheme.apply());
      window.addEventListener('storage', (event) => event.key === 'theme' && window.appTheme.apply());
    }
  })();
</script>
