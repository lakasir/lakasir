{{--
  The layout's single confirm sheet. Opened by the window event `app-confirm`:
  { component, method, params, title, message, confirmLabel, danger }
  On confirm it calls `method(...params)` on the Livewire component with id `component`.
  PHP: the ConfirmsDeletion concern, or $this->dispatch('app-confirm', component: $this->getId(), method: 'archive', params: [$id], title: '...').
--}}
<div x-data="{
    c: {},
    open(detail) { this.c = Array.isArray(detail) ? detail[0] : detail; sheet = '__confirm'; },
    run() {
        const c = this.c;
        sheet = null;
        if (c.component && c.method) Livewire.find(c.component)?.call(c.method, ...(c.params || []));
    },
}" @app-confirm.window="open($event.detail)">
  <x-ui.sheet name="__confirm" width="max-w-[420px]" data-test="confirm-host">
    <x-slot:heading><span x-text="c.title"></span></x-slot:heading>
    <p class="text-sm text-pos-muted" x-show="c.message" x-text="c.message"></p>
    <x-slot:footer>
      <div class="flex gap-2">
        <x-ui.button variant="ghost" class="flex-1" @click="sheet = null">{{ __('Cancel') }}</x-ui.button>
        <button type="button" class="inline-flex h-11 flex-1 items-center justify-center px-4 text-sm font-semibold text-white"
          :class="c.danger ? 'bg-pos-danger' : 'bg-pos-primary'" @click="run()" data-test="confirm-host-ok"
          x-text="c.confirmLabel || @js(__('Confirm'))"></button>
      </div>
    </x-slot:footer>
  </x-ui.sheet>
</div>
