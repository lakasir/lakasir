<div wire:poll.2s="pollLogs" x-data="{ busy: false }"
  x-init="window.addEventListener('beforeunload', e => { if (busy) { e.preventDefault(); e.returnValue = ''; } })">
  <x-ui.top-bar :title="__('Software Update')" :back="route('app.more')" />

  <x-ui.page>
    <p class="text-sm text-pos-muted">{{ __('Manage your version and keep Lakasir up to date.') }}</p>

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Current Version')" :value="'v' . $currentVersion" />
        <x-ui.detail :label="__('Latest Version')">
          <span class="flex items-center justify-end gap-2">
            <span class="pos-num">v{{ $latestVersion }}</span>
            @if ($updateAvailable)
              <x-ui.badge color="warning" data-test="update-available">{{ __('Update Available') }}</x-ui.badge>
            @else
              <x-ui.badge color="success">{{ __('Up to Date') }}</x-ui.badge>
            @endif
          </span>
        </x-ui.detail>
      </dl>
    </x-ui.card>

    @if (!empty($changelog))
      <x-ui.card title="Changelog" x-data="{ expanded: false }">
        <div class="prose prose-sm max-w-none dark:prose-invert">
          {!! \Illuminate\Support\Str::markdown(implode("\n", array_slice($changelog, 0, 15))) !!}
        </div>
        @if (count($changelog) > 15)
          <div x-cloak x-show="expanded" class="prose prose-sm mt-2 max-w-none dark:prose-invert">
            {!! \Illuminate\Support\Str::markdown(implode("\n", array_slice($changelog, 15))) !!}
          </div>
          <button type="button" class="mt-3 text-sm font-semibold text-pos-primary" @click="expanded = !expanded"
            x-text="expanded ? @js(__('Show less')) : @js(__('Read more'))"></button>
        @endif
      </x-ui.card>
    @endif

    @if ($updateLog !== '')
      <div class="h-72 overflow-y-auto bg-gray-900 p-3 font-mono text-xs text-green-400" data-test="update-log">
        @foreach (explode("\n", $updateLog) as $line)
          @if (trim($line) !== '')
            <div>{{ $line }}</div>
          @endif
        @endforeach
      </div>
    @endif

    <x-ui.action-bar>
      @if ($updateAvailable)
        <x-ui.button block icon="heroicon-m-arrow-down-tray" wire:click="updateApp" loading="updateApp"
          @click="busy = true" :disabled="$updateLog !== ''" data-test="update-install">
          {{ $updateLog !== '' ? __('Downloading') . '...' : __('Download & Install v') . $latestVersion }}
        </x-ui.button>
      @else
        <div class="flex w-full flex-col gap-2">
          @if ($hasPreviousVersion && $this->allows('can restore app'))
            <x-ui.button variant="secondary" block icon="heroicon-m-arrow-uturn-left" wire:click="restoreApp"
              loading="restoreApp" data-test="update-restore">{{ __('Restore Previous Version') }}</x-ui.button>
          @endif
          <x-ui.button block disabled>
            {{ $currentVersion !== '0.0.0' ? __('You\'re on the latest version') : __('You\'re on the development version') }}
          </x-ui.button>
        </div>
      @endif
    </x-ui.action-bar>
  </x-ui.page>
</div>
