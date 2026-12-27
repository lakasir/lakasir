<div>
  <x-ui.top-bar :title="__('More')" />

  <x-ui.page>
    <x-ui.card :padding="false">
      <div class="flex items-center gap-3 p-4">
        <x-ui.avatar :name="$user->name ?: $user->email" round />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-semibold">{{ $user->name ?: $user->email }}</p>
          <p class="truncate text-xs text-pos-muted">{{ $user->email }}</p>
          @if ($company)
            <p class="truncate text-xs text-pos-muted">{{ $company->name }}</p>
          @endif
        </div>
        @if ($this->canSwitchShop())
          <x-ui.button variant="secondary" size="sm" icon="heroicon-m-arrows-right-left" :href="route('app.shops.switch')"
            data-test="more-switch-shop">{{ __('Switch shop') }}</x-ui.button>
        @endif
      </div>
    </x-ui.card>

    <x-ui.list>
      <x-ui.list-item :title="__('Dashboard')" icon="heroicon-o-home" :href="route('app.dashboard')" data-test="more-app.dashboard" />
    </x-ui.list>

    @foreach ($this->groups as $group)
      <section class="space-y-2" wire:key="more-group-{{ $loop->index }}">
        <x-ui.section-header :title="$group['label']" class="px-1" />
        <x-ui.list>
          @foreach ($group['items'] as $item)
            <x-ui.list-item wire:key="more-{{ $item['route'] }}" :title="$item['label']" :icon="$item['icon']" :href="$item['url']"
              data-test="more-{{ $item['route'] }}" />
          @endforeach
        </x-ui.list>
      </section>
    @endforeach

    <section class="space-y-2">
      <x-ui.section-header :title="__('Appearance')" class="px-1" />
      <x-ui.theme-switcher />
    </section>

    <x-ui.list>
      <x-ui.list-item :title="__('Change interface')" icon="heroicon-o-arrows-right-left" :href="route('onboard', ['from' => 'setting'])" :navigate="false" />
      <x-ui.list-item :title="__('Open the admin panel')" icon="heroicon-o-computer-desktop" href="{{ url('/member') }}"
        :chevron="false" :navigate="false" />
    </x-ui.list>

    <form method="POST" action="{{ route('app.logout') }}">
      @csrf
      <x-ui.button type="submit" variant="ghost" block class="text-pos-danger"
        icon="heroicon-m-arrow-right-start-on-rectangle" data-test="logout">
        {{ __('Sign out') }}
      </x-ui.button>
    </form>
  </x-ui.page>
</div>
