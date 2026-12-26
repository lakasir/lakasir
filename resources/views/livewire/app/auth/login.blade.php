<div>
  <h1 class="text-2xl font-semibold">{{ __('Sign in') }}</h1>
  <p class="mt-1 text-sm text-pos-muted">{{ __('Use the same account as the admin panel.') }}</p>

  <form wire:submit="authenticate" class="mt-6 space-y-4">
    <x-ui.input wire:model="email" type="email" :label="__('Email')" autocomplete="username" inputmode="email"
      autofocus required data-test="login-email" />
    <x-ui.input wire:model="password" type="password" :label="__('Password')" autocomplete="current-password" required
      data-test="login-password" />
    <x-ui.checkbox wire:model="remember" :label="__('Remember me')" />
    <x-ui.button type="submit" size="lg" block loading="authenticate" data-test="login-submit">
      {{ __('Sign in') }}
    </x-ui.button>
  </form>

  <p class="mt-8 text-center text-xs text-pos-muted">
    <a href="{{ route('onboard') }}" class="underline">{{ __('Change interface') }}</a>
  </p>

  <p class="mt-2 text-center text-xs text-pos-muted">
    <a href="{{ url('/member') }}" class="underline">{{ __('Open the admin panel') }}</a>
  </p>
</div>
