{{--
  Detail screens: one related list (items, payments, history). Order inside: section header, optional summary
  <x-ui.stat>s, <x-ui.scan-input> + add button where items are added, the <x-ui.list inset> or
  <x-ui.empty-state compact>, then the totals card (once, at the end).
  <x-ui.detail-section :title="__('Items')" data-test="purchasing-stocks"> ... </x-ui.detail-section>
--}}
@props(['title'])
<section {{ $attributes->class(['space-y-2']) }}>
  <x-ui.section-header :title="$title" />
  {{ $slot }}
</section>
