{{--
  A page-local confirm sheet with a fixed action.
  <x-ui.confirm-sheet name="void-sale" title="Void this sale?" message="Stock is returned." confirm-label="Void"
    action="voidSale" danger />
  Open with `sheet = 'void-sale'`. action: a Livewire call expression ("voidSale", "voidSale(5)");
  confirm: an Alpine expression instead (local-first cashier).
  For delete in lists, prefer the ConfirmsDeletion concern (it uses the layout's confirm host).
--}}
@props([
    'name',
    'title',
    'message' => null,
    'confirmLabel' => null,
    'cancelLabel' => null,
    'action' => null,
    'confirm' => null,
    'danger' => false,
])
<x-ui.sheet :name="$name" :title="$title" width="max-w-[420px]">
  @if ($message)
    <p class="text-sm text-pos-muted">{{ $message }}</p>
  @endif
  {{ $slot }}
  <x-slot:footer>
    <div class="flex gap-2">
      <x-ui.button variant="ghost" class="flex-1" @click="sheet = null">{{ $cancelLabel ?? __('Cancel') }}</x-ui.button>
      @if ($confirm)
        <x-ui.button :variant="$danger ? 'danger' : 'primary'" class="flex-1" @click="sheet = null; {{ $confirm }}"
          data-test="confirm-{{ $name }}">
          {{ $confirmLabel ?? __('Confirm') }}
        </x-ui.button>
      @else
        <x-ui.button :variant="$danger ? 'danger' : 'primary'" class="flex-1" wire:click="{{ $action }}"
          :loading="$action" @click="sheet = null" data-test="confirm-{{ $name }}">
          {{ $confirmLabel ?? __('Confirm') }}
        </x-ui.button>
      @endif
    </div>
  </x-slot:footer>
</x-ui.sheet>
