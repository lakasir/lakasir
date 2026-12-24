{{--
  Page body padding: <x-ui.page> ... </x-ui.page>. flush: no horizontal padding (edge-to-edge lists).
  form: from 840px a centred card (max-w-2xl). Default: on for the page of a FormScreen.
--}}
@props(['flush' => false, 'form' => null])
@php
  $form = $form ?? \Livewire\Livewire::current() instanceof \App\Livewire\App\FormScreen;
@endphp
<div {{ $attributes->class([
    'space-y-4 py-4',
    'px-4 pos:px-6' => !$flush,
    'pos:mx-auto pos:my-6 pos:max-w-2xl pos:border pos:border-pos-border pos:bg-pos-surface pos:!px-8 pos:py-6' => $form,
]) }}>
  {{ $slot }}
</div>
