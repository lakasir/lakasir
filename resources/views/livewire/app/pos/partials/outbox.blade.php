{{--
  Unsent sales and cash movements of this device (pos.js, appPos; store unsentEntries): waiting, sending, held for a shift
  or refused. Send now, retry, discard, print (sales). Sent records stay in the store for 3 days but are not listed: one row
  counts what was sent today (store sentToday) and opens the sales list. Nothing unsent: an empty state.
  Opened from the top bar badge and the POS menu (window event app-pos-outbox, #offline-outbox).
  While offline it starts with what offline mode means and what still needs a connection.
--}}
@php($canReadSellings = \Illuminate\Support\Facades\Route::has('app.sellings.index') && \App\Livewire\App\Support\Access::allows('read selling'))
<x-ui.sheet name="pos-outbox" :title="__('Unsent')">
  <div class="space-y-3" data-test="offline-outbox">
    <div x-show="ready && !s.online" class="space-y-1 border-b border-pos-border pb-3 text-sm" data-test="offline-explainer">
      <p class="font-semibold text-pos-danger">{{ __('Offline') }}</p>
      <p>{{ __('No connection. Sales are saved on this device and sent when the connection is back.') }}</p>
      <p class="text-xs text-pos-muted">{{ __('Online only: vouchers, credit sales, friend price and custom total, opening or closing a shift, sales history.') }}</p>
    </div>
    <div x-show="ready && s.unsent > 0" class="flex items-center gap-2">
      <p class="flex-1 text-sm text-pos-muted" x-text="ready ? t(':count unsent', { count: s.unsent }) : ''"></p>
      <x-ui.button size="sm" variant="secondary" icon="heroicon-m-arrow-path" @click="s.sync()"
        x-bind:disabled="!ready || s.syncing || !s.online" data-test="offline-sync-now">{{ __('Send now') }}</x-ui.button>
    </div>
    <p x-show="ready && s.authNeeded" class="text-sm text-pos-danger">{{ __('Sign in again to send the unsent sales.') }}</p>
    <template x-for="entry in (ready ? s.unsentEntries : [])" :key="entry.client_reference">
      <div class="border border-pos-border bg-pos-surface p-3" :data-test="(entry.kind === 'cash' ? 'offline-cash-' : 'offline-sale-') + entry.status">
        <div class="flex items-start gap-2">
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-semibold" x-text="entryTitle(entry)"></p>
            <p x-show="entry.kind === 'cash'" class="truncate text-sm" x-text="entry.payload?.reason || ''"></p>
            <p class="text-xs text-pos-muted" x-text="new Date(entry.created_at).toLocaleString()"></p>
          </div>
          <span class="pos-num text-sm font-semibold" x-text="entryAmount(entry)"></span>
          <span class="inline-flex shrink-0 items-center gap-1 bg-pos-fill px-2 py-0.5 text-xs font-semibold"
            :class="{
                'text-pos-success': statusColor(entry.status) === 'success',
                'text-pos-warning': statusColor(entry.status) === 'warning',
                'text-pos-danger': statusColor(entry.status) === 'danger',
            }"
            x-text="statusLabel(entry.status)"></span>
        </div>
        <p x-show="entry.status === 'held' || entry.status === 'rejected'" class="mt-2 text-sm text-pos-danger" x-text="entry.result?.message || ''"></p>
        <ul x-show="errorList(entry).length > 1" class="mt-1 space-y-1 text-xs text-pos-danger">
          <template x-for="message in errorList(entry)"><li x-text="message"></li></template>
        </ul>
        <ul x-show="(entry.result?.differences || []).length > 0" class="mt-2 space-y-1 text-sm text-pos-warning">
          <template x-for="difference in entry.result?.differences || []"><li x-text="differenceText(difference)"></li></template>
        </ul>
        <div class="mt-2 flex flex-wrap gap-2">
          <x-ui.button size="sm" variant="ghost" icon="heroicon-m-printer" x-show="entry.kind !== 'cash'" @click="printRecord(entry)">{{ __('Print') }}</x-ui.button>
          <x-ui.button size="sm" variant="secondary" icon="heroicon-m-arrow-path"
            x-show="entry.status === 'held' || entry.status === 'rejected'" @click="s.retry(entry.client_reference)"
            x-bind:disabled="!s.online">{{ __('Try again') }}</x-ui.button>
          <x-ui.button size="sm" variant="ghost" class="text-pos-danger" icon="heroicon-m-trash"
            x-show="entry.status === 'held' || entry.status === 'rejected' || entry.status === 'pending'"
            @click="confirm(t(entry.kind === 'cash' ? 'Discard this cash movement? It was not stored on the server.' : 'Discard this sale? It was not stored on the server.')) && s.discard(entry.client_reference)">{{ __('Discard') }}</x-ui.button>
        </div>
      </div>
    </template>
    <div x-show="ready && s.unsent === 0" data-test="offline-outbox-empty">
      <x-ui.empty-state icon="heroicon-o-cloud-arrow-up" :title="__('Everything is sent')" />
    </div>
    @if ($canReadSellings)
      <ul x-show="ready && s.sentToday > 0" class="border border-pos-border bg-pos-surface">
        <x-ui.list-item icon="heroicon-o-check-circle" bind-title="ready ? t(':count sent today', { count: s.sentToday }) : ''"
          :href="route('app.sellings.index')" @click="sheet = null" x-bind:class="!online && 'pointer-events-none opacity-50'"
          data-test="offline-outbox-sent-today" />
      </ul>
    @else
      <p x-show="ready && s.sentToday > 0" class="text-sm text-pos-muted" data-test="offline-outbox-sent-today"
        x-text="ready ? t(':count sent today', { count: s.sentToday }) : ''"></p>
    @endif
  </div>
</x-ui.sheet>
