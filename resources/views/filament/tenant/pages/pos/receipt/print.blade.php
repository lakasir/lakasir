{{--
  Printable receipt for $sellingId, rendered into #pos-print-area by POS::printReceipt().
  Narrow, black on white; the paper width comes from localStorage['pos.paperWidth'] ('58mm' | '80mm',
  default 80mm) and is set as --pos-paper-width on the print area (pos.css sizes it). Owner: history area.
--}}
@php
  $printSelling = can('read selling') || can('create selling')
      ? \App\Filament\Tenant\Pages\POS::receiptSelling((int) $sellingId)
      : null;
@endphp
<div x-data x-init="(() => { try {
    const w = localStorage.getItem('pos.paperWidth');
    $root.closest('#pos-print-area')?.style.setProperty('--pos-paper-width', w === '58mm' ? '58mm' : '80mm');
} catch (e) {} })()" class="bg-white px-[3mm] py-[2mm] text-black" data-test="pos-receipt-print">
  @if ($printSelling)
    @include('filament.tenant.pages.pos.receipt.receipt', ['selling' => $printSelling])
  @endif
</div>
