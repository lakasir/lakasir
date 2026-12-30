<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit role') : __('New role')" :back="route('app.roles.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required />

      <x-ui.search-bar wire:model.live.debounce.300ms="permissionSearch" :placeholder="__('Search permissions')" />

      @foreach (['web_permissions' => [__('Web app permissions'), $this->webOptions], 'mobile_permissions' => [__('Mobile app permissions'), $this->mobileOptions]] as $field => [$title, $options])
        <x-ui.card :title="$title" wire:key="permissions-{{ $field }}" data-test="{{ $field }}">
          <x-slot:header>
            @if ($options->isNotEmpty())
              <x-ui.button size="sm" variant="ghost" wire:click="toggleAll('{{ $field }}')" data-test="toggle-{{ $field }}">{{ __('Toggle all') }}</x-ui.button>
            @endif
          </x-slot:header>
          @if ($options->isEmpty())
            <p class="text-sm text-pos-muted">{{ __('No permissions found.') }}</p>
          @else
            <div class="grid grid-cols-1 gap-x-4 pos:grid-cols-2">
              @foreach ($options as $id => $name)
                <x-ui.checkbox wire:key="{{ $field }}-{{ $id }}" wire:model="form.{{ $field }}" value="{{ $id }}" :label="$name" />
              @endforeach
            </div>
          @endif
        </x-ui.card>
      @endforeach

      @if ($this->isEditing() && \Illuminate\Support\Facades\Gate::allows('delete', $this->record))
        <x-ui.danger-zone data-test="role-delete"
          wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($form['name'] ?? '') }})" />
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
