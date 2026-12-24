{{-- Printable shift report, $report = PosReceipts::shiftReport(). Same layout as POS v2 shift/report. --}}
@php
  $posShift = app(\App\Services\MobileApp\Pos\PosShift::class);
  $line = 'display:flex;justify-content:space-between;gap:2mm;padding:0.4mm 0;';
  $rule = 'border:0;border-top:1px dashed #000;margin:2mm 0;';
@endphp
<div data-test="pos-shift-report"
  style="width:100%;box-sizing:border-box;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:11px;line-height:1.35;">
  <p style="text-align:center;font-size:15px;font-weight:700;margin:0;">{{ app(\App\Services\MobileApp\Pos\PosReceipts::class)->shopName() }}</p>
  <hr style="{{ $rule }}">
  <p style="text-align:center;font-weight:700;margin:0;text-transform:uppercase;">{{ __('Shift report') }}</p>
  <hr style="{{ $rule }}">
  <div style="{{ $line }}"><span>{{ __('Shift') }}</span><span>#{{ $report['id'] }}</span></div>
  @if ($report['opened_at'])
    <div style="{{ $line }}"><span>{{ __('Opened') }}</span><span>{{ $report['opened_at'] }}</span></div>
  @endif
  @if ($report['opened_by'])
    <div style="{{ $line }}"><span>{{ __('Opened by') }}</span><span>{{ $report['opened_by']['name'] ?? '#' . $report['opened_by']['id'] }}</span></div>
  @endif
  @if ($report['closed_at'])
    <div style="{{ $line }}"><span>{{ __('Closed') }}</span><span>{{ $report['closed_at'] }}</span></div>
  @endif
  @if ($report['closed_by'])
    <div style="{{ $line }}"><span>{{ __('Closed by') }}</span><span>{{ $report['closed_by']['name'] ?? '#' . $report['closed_by']['id'] }}</span></div>
  @endif
  <hr style="{{ $rule }}">
  <p style="font-weight:700;margin:0 0 1mm;">{{ __('Cash in the till') }}</p>
  <div style="{{ $line }}"><span>{{ __('Starting cash') }}</span><span>{{ price_format((float) $report['opening_cash']) }}</span></div>
  <div style="{{ $line }}"><span>{{ __('Cash sales') }}</span><span>{{ price_format((float) $report['cash_sales']) }}</span></div>
  <div style="{{ $line }}"><span>{{ __('Cash in') }}</span><span>{{ price_format((float) $report['cash_in']) }}</span></div>
  <div style="{{ $line }}"><span>{{ __('Cash out') }}</span><span>-{{ price_format((float) $report['cash_out']) }}</span></div>
  <div style="{{ $line }}"><span>{{ __('Expected cash') }}</span><span>{{ price_format((float) $report['expected_cash']) }}</span></div>
  <div style="{{ $line }}"><span>{{ __('Counted cash') }}</span><span>{{ $report['counted_cash'] === null ? '-' : price_format((float) $report['counted_cash']) }}</span></div>
  @if ($report['difference'] !== null)
    <div style="{{ $line }}font-weight:700;"><span>{{ __('Difference') }}</span><span>{{ $posShift->signedMoney((float) $report['difference']) }}</span></div>
  @endif
  @if (count($report['movements']))
    <hr style="{{ $rule }}">
    <p style="font-weight:700;margin:0 0 1mm;">{{ __('Cash in / out') }}</p>
    @foreach ($report['movements'] as $movement)
      <div style="{{ $line }}"><span>{{ $movement['reason'] }}</span><span>{{ $movement['type'] === 'out' ? '-' : '+' }}{{ price_format((float) $movement['amount']) }}</span></div>
    @endforeach
  @endif
  <hr style="{{ $rule }}">
  <div style="{{ $line }}"><span>{{ __('Number of sales') }}</span><span>{{ $report['sales_count'] }}</span></div>
  <div style="{{ $line }}font-weight:700;"><span>{{ __('Sales total') }}</span><span>{{ price_format((float) $report['sales_total']) }}</span></div>
  @if (count($report['non_cash']))
    <hr style="{{ $rule }}">
    <p style="font-weight:700;margin:0 0 0.5mm;">{{ __('Non-cash') }}</p>
    @foreach ($report['non_cash'] as $row)
      <div style="{{ $line }}"><span>{{ $row['name'] ?? __('Other') }} ({{ $row['count'] }})</span><span>{{ price_format((float) $row['gross']) }}</span></div>
    @endforeach
  @endif
  <hr style="{{ $rule }}">
  <p style="text-align:center;margin:0;">{{ __('Printed') }} {{ now($posShift->timezone())->translatedFormat('j M Y, H:i') }}</p>
</div>
