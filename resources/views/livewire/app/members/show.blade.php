<div>
  <x-ui.top-bar :title="$this->member->name" :back="route('app.members.index')">
    <x-slot:actions>
      @if ($this->allows('update member'))
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.members.edit', ['record' => $recordId])" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail label="ID" :value="$this->member->id" />
        <x-ui.detail :label="__('Name')" :value="$this->member->name" />
        <x-ui.detail :label="__('Code')" :value="$this->member->code ?: '—'" />
        <x-ui.detail :label="__('Identity type')" :value="$this->member->identity_type ? strtoupper($this->member->identity_type) : '—'" />
        <x-ui.detail :label="__('Identity number')" :value="$this->member->identity_number ?: '—'" />
        <x-ui.detail :label="__('Address')" :value="$this->member->address ?: '—'" />
        <x-ui.detail :label="__('Contact')" :value="$this->member->email ?: '—'" />
        <x-ui.detail :label="__('Joined date')" :value="$this->joinedDate()" />
      </dl>
    </x-ui.card>

    @if ($this->canSeeSellings())
      <x-ui.detail-section :title="__('Transaction History')" data-test="member-sellings">
        <x-ui.search-bar wire:model.live.debounce.400ms="sellingSearch" :placeholder="__('Search code')" />
        @if ($this->sellingRows->isEmpty())
          <x-ui.empty-state compact icon="heroicon-o-banknotes" :title="__('No transactions yet')" />
        @else
          <x-ui.list inset>
            @foreach ($this->sellingRows->take($sellingLimit) as $selling)
              <x-ui.list-item wire:key="selling-{{ $selling->id }}" :title="$selling->code"
                :subtitle="$this->sellingSubtitle($selling)"
                :meta="price_format((float) $selling->grand_total_price)" :href="$this->sellingUrl($selling->id)">
                <x-slot:trailing>
                  <x-ui.status-badge :status="\App\Livewire\App\Support\StatusBadge::paid((bool) $selling->is_paid)" :icon="false" />
                </x-slot:trailing>
              </x-ui.list-item>
            @endforeach
          </x-ui.list>
          <x-ui.infinite-scroll :has-more="$this->sellingRows->count() > $sellingLimit" method="loadMoreSellings" />
        @endif
      </x-ui.detail-section>
    @endif

    @if ($this->allows('delete member'))
      <x-ui.danger-zone data-test="member-delete"
        wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($this->member->name) }})" />
    @endif
  </x-ui.page>
</div>
