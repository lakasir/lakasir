<x-ui.card :title="__('Grand Total')" :padding="false" data-test="report-totals">
  <dl class="divide-y divide-pos-border">
    @foreach ($rows as $label => $value)
      <x-ui.detail :label="$label" :value="$value" />
    @endforeach
  </dl>
</x-ui.card>
