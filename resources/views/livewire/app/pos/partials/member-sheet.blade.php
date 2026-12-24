{{-- Member sheet (PicksMember): search, pick or clear the order's member. --}}
@if (\App\Services\MobileApp\Pos\PosCart::membersEnabled())
  @php $currentMemberId = $this->cart->order()['member_id'] ?? null; @endphp
  <x-ui.sheet name="member" :title="__('Member')">
    <div class="space-y-3" data-test="pos-member-sheet">
      <x-ui.search-bar wire:model.live.debounce.400ms="memberSearch" :placeholder="__('Search name, email or code')" />
      <x-ui.list>
        @if ($currentMemberId)
          <x-ui.list-item icon="heroicon-o-x-mark" :title="__('No member')" wire:click="selectMember(null)" data-test="pos-member-clear" />
        @endif
        @forelse ($this->memberResults as $result)
          <x-ui.list-item wire:key="pos-member-{{ $result->id }}" :title="$result->name"
            :subtitle="collect([$result->code, $result->email])->filter()->join(' · ')" avatar
            wire:click="selectMember({{ $result->id }})" data-test="pos-member-{{ $result->id }}">
            @if ((int) $currentMemberId === $result->id)
              <x-slot:trailing><x-ui.badge color="primary">{{ __('Selected') }}</x-ui.badge></x-slot:trailing>
            @endif
          </x-ui.list-item>
        @empty
          <li class="px-4 py-6 text-center text-sm text-pos-muted">{{ __('No members found') }}</li>
        @endforelse
      </x-ui.list>
      @if (\Illuminate\Support\Facades\Route::has('app.members.create') && $this->allows('create member'))
        <x-ui.button variant="secondary" block icon="heroicon-m-plus" :href="route('app.members.create')">{{ __('New member') }}</x-ui.button>
      @endif
    </div>
  </x-ui.sheet>
@endif
