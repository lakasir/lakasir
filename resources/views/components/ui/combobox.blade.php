{{--
  Searchable single select for phones: an input that opens an inline list. Bound through wire:model (entangled).
  Server search: `search` names a Livewire method (string $query): array of {value, label, description?, image?};
  give the label of the current value with `selected-label`.
  <x-ui.combobox wire:model.live="item.product_id" :label="__('Product')" search="searchProducts"
    :selected-label="$this->selectedProduct?->name" />
  Props: label, required, placeholder, search, selectedLabel, emptyText, scan (true: barcode button dispatching
  app-barcode-scan). Keys: arrows, Enter, Escape.
--}}
@props([
    'label' => null,
    'required' => false,
    'placeholder' => null,
    'search',
    'selectedLabel' => null,
    'emptyText' => null,
    'scan' => false,
])
@php
  $wireModel = $attributes->wire('model');
  $model = $wireModel->value();
  $live = $wireModel->hasModifier('live');
  $id = $attributes->get('id') ?? 'cb-' . str_replace('.', '-', (string) $model);
  $invalid = $model && $errors->has($model);
  $current = $model ? data_get($this, $model) : null;
@endphp
<x-ui.field :label="$label" :for="$id" :error="$model" :required="$required">
  <div wire:key="{{ $id }}-{{ is_scalar($current) ? $current : '' }}"
    {{ $attributes->whereDoesntStartWith('wire:model')->except('id')->class(['relative']) }}
    x-data="{
        get value() { return this.$wire.get(@js($model)) },
        set value(v) { this.$wire.set(@js($model), v, @js($live)) },
        remote: @js($search),
        label: @js($selectedLabel),
        query: @js((string) $selectedLabel),
        open: false,
        active: -1,
        results: [],
        loading: false,
        timer: null,
        show() {
            if (this.open) return;
            this.open = true;
            this.query = '';
            this.active = -1;
            this.fetch();
        },
        close() {
            this.open = false;
            this.active = -1;
            this.query = this.label ?? '';
        },
        type() {
            this.open = true;
            this.active = -1;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.fetch(), 300);
        },
        async fetch() {
            const term = this.query;
            this.loading = true;
            try {
                const rows = await this.$wire.call(this.remote, term);
                if (term === this.query) this.results = Array.isArray(rows) ? rows : [];
            } finally {
                this.loading = false;
            }
        },
        move(step) {
            if (!this.open) return this.show();
            const count = this.results.length;
            if (count) this.active = (this.active + step + count) % count;
        },
        enter() {
            const option = this.results[Math.max(this.active, 0)];
            if (this.open && option) this.choose(option);
        },
        choose(option) {
            this.label = option.label;
            this.value = option.value;
            this.close();
        },
        clear() {
            this.label = null;
            this.value = null;
            this.close();
            this.$refs.input.focus();
        },
        isSelected(option) {
            return this.value !== null && String(option.value) === String(this.value);
        },
    }"
    x-on:click.outside="if (open) close()">
    <div @class([
        'flex h-11 items-center border bg-pos-surface focus-within:border-pos-primary',
        'border-pos-danger' => $invalid,
        'border-pos-input-border' => !$invalid,
    ])>
      <x-ui.icon name="heroicon-m-magnifying-glass" class="ml-3 h-5 w-5 shrink-0 text-pos-muted" />
      <input type="text" id="{{ $id }}" x-ref="input" x-model="query" role="combobox" autocomplete="off"
        aria-autocomplete="list" aria-controls="{{ $id }}-list" :aria-expanded="open"
        :aria-activedescendant="open && active >= 0 ? '{{ $id }}-opt-' + active : null"
        :placeholder="open && label ? label : @js($placeholder ?? __('Search...'))"
        x-on:focus="show()" x-on:click="show()" x-on:input="type()"
        x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
        x-on:keydown.enter.prevent="enter()" x-on:keydown.tab="close()"
        x-on:keydown.escape="if (open) { $event.stopPropagation(); close(); $refs.input.blur() }"
        class="h-full min-w-0 flex-1 border-0 bg-transparent px-3 text-sm text-pos-text placeholder:text-pos-muted focus:ring-0"
        data-test="combobox-{{ $model }}" />
      <x-ui.spinner x-cloak x-show="loading" class="mr-2 h-4 w-4 shrink-0" />
      <button type="button" x-cloak x-show="value !== null && value !== ''" x-on:click="clear()"
        class="flex h-full w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
        aria-label="{{ __('Clear') }}" data-test="combobox-clear-{{ $model }}">
        <x-ui.icon name="heroicon-m-x-mark" class="h-5 w-5" />
      </button>
      @if ($scan)
        <button type="button" x-on:click="$dispatch('app-barcode-scan')"
          class="flex h-full w-11 shrink-0 items-center justify-center border-l border-pos-border text-pos-muted hover:text-pos-primary"
          aria-label="{{ __('Scan') }}">
          <x-ui.icon name="heroicon-o-qr-code" class="h-5 w-5" />
        </button>
      @endif
    </div>
    <ul x-cloak x-show="open" id="{{ $id }}-list" role="listbox"
      class="max-h-64 divide-y divide-pos-border overflow-y-auto border border-t-0 border-pos-input-border bg-pos-surface">
      <template x-for="(option, index) in results" :key="String(option.value)">
        <li role="option" :id="'{{ $id }}-opt-' + index" :aria-selected="isSelected(option)"
          x-on:mousedown.prevent="choose(option)" x-on:mouseenter="active = index"
          :class="active === index ? 'bg-pos-fill' : ''"
          class="flex min-h-11 cursor-pointer items-center gap-3 px-3 py-2">
          <template x-if="option.image">
            <img :src="option.image" alt="" class="h-9 w-9 shrink-0 border border-pos-border object-cover">
          </template>
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-medium text-pos-text" x-text="option.label"></span>
            <span x-show="option.description" class="block truncate text-xs text-pos-muted" x-text="option.description"></span>
          </span>
          <x-ui.icon name="heroicon-m-check" x-show="isSelected(option)" class="h-4 w-4 shrink-0 text-pos-primary" />
        </li>
      </template>
      <li x-show="!loading && results.length === 0" class="px-3 py-3 text-sm text-pos-muted">
        {{ $emptyText ?? __('No results') }}
      </li>
    </ul>
  </div>
</x-ui.field>
