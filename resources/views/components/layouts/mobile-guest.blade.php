{{-- Mobile app guest layout (login). No navigation, POS v2 tokens, blueprint-free plain page. --}}
@props(['title' => null, 'wide' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <x-ui.theme-script />
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="icon" href="{{ url('favicon.ico') }}">
  <title>{{ $title ? $title . ' · ' : '' }}{{ config('app.name', 'Lakasir') }}</title>
  <style>[x-cloak] { display: none !important; }</style>
  @vite(['resources/css/mobile.css', 'resources/js/mobile.js'])
  @livewireStyles
</head>

<body class="pos min-h-dvh bg-pos-page font-sans text-pos-text antialiased">
  <main
    class="mx-auto flex min-h-dvh w-full {{ $wide ? 'max-w-2xl' : 'max-w-md' }} flex-col justify-center px-5 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-[max(1.5rem,env(safe-area-inset-top))]">
    <div class="mb-8 flex items-center gap-3">
      <img src="{{ asset('assets/logo/image.png') }}" alt="" class="h-10 w-10 object-contain">
      <span class="text-xl font-semibold">{{ config('app.name', 'Lakasir') }}</span>
    </div>
    {{ $slot }}
  </main>
  @livewireScripts
</body>

</html>
