{{--
  Page body padding: <x-ui.page> ... </x-ui.page>. The page of a FormScreen is a centred card (max-w-2xl) from 840px.
--}}
@php
  $form = \Livewire\Livewire::current() instanceof \App\Livewire\App\FormScreen;
@endphp
<div {{ $attributes->class([
    'space-y-4 px-4 py-4 pos:px-6',
    'pos:mx-auto pos:my-6 pos:max-w-2xl pos:border pos:border-pos-border pos:bg-pos-surface pos:!px-8 pos:py-6' => $form,
]) }}>
  {{ $slot }}
</div>
