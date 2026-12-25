<div x-data="{
    print() {
        const source = this.$refs.labels;
        if (!source || !source.children.length) return;
        const win = window.open('', '_blank');
        if (!win) return;
        win.document.write('<!DOCTYPE html><html><head><title>' + document.title + '</title><style>body{margin:0;font-family:sans-serif}</style></head><body>' + source.outerHTML + '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(() => { win.print(); win.close(); }, 300);
    },
}">
  <x-ui.top-bar :title="__('Print Label')" :back="route('app.products.show', ['record' => $recordId])" />

  <x-ui.page>
    <x-ui.card :title="__('Product setting')">
      <div class="space-y-4">
        <x-ui.input :value="$this->product->name" :label="__('Product')" readonly />
        @if ($this->barcodeOptions() !== [])
          <x-ui.select wire:model="data.barcode" :label="__('Barcode')" :options="$this->barcodeOptions()" required />
        @endif
        <x-ui.stepper wire:model="data.qty" :min="1" :max="500" :label="__('Qty')" />
        <p class="text-xs text-pos-muted">{{ __('Define how many time the product will be printed') }}</p>
      </div>
    </x-ui.card>

    <x-ui.card :title="__('Print setting')">
      <div class="space-y-4">
        <x-ui.tabs variant="segmented" wire:model="data.items_per_row" :options="[
            1 => '1',
            2 => '2',
            3 => '3',
            4 => '4',
        ]" />
        <p class="text-xs text-pos-muted">{{ __('Items per row') }}</p>
        <x-ui.input wire:model="data.vertical_gap" type="number" inputmode="numeric" :label="__('Vertical gap')" suffix="px" />
        <x-ui.input wire:model="data.horizontal_gap" type="number" inputmode="numeric" :label="__('Horizontal gap')" suffix="px" />
      </div>
    </x-ui.card>

    @if ($labels !== [])
      <x-ui.card :title="__('Preview')" :padding="false">
        <div class="overflow-auto p-2">
          <div x-ref="labels" data-test="label-preview"
            style="display:grid;grid-template-columns:repeat({{ (int) $data['items_per_row'] }},minmax(0,1fr));column-gap:{{ (int) $data['horizontal_gap'] }}px;row-gap:{{ (int) $data['vertical_gap'] }}px;">
            @foreach ($labels as $label)
              <div style="border:1px solid #000;padding:8px;text-align:center;color:#000;background:#fff;">
                <p style="margin:0;font-weight:700;">{{ $label['name'] }}</p>
                <p style="margin:0;">{{ $label['price'] }}</p>
                <div style="display:flex;justify-content:center;">{!! $label['barcode_html'] !!}</div>
                <p style="margin:0;">{{ $label['barcode'] }}</p>
              </div>
            @endforeach
          </div>
        </div>
      </x-ui.card>
    @endif

    <x-ui.action-bar>
      <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-cog-6-tooth" wire:click="applySetting" loading
        data-test="label-apply">{{ __('Apply setting') }}</x-ui.button>
      <x-ui.button class="flex-1" icon="heroicon-m-printer" @click="$wire.applySetting().then(() => $nextTick(() => print()))"
        data-test="label-print">{{ __('Print') }}</x-ui.button>
    </x-ui.action-bar>
  </x-ui.page>
</div>
