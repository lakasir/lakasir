{{--
  Printable shift report, $cashDrawerId. Owner: shift area.
  Black on white, fluid to the print area (width var(--pos-paper-width): 58 or 80 mm), same layout as the mobile app's
  ShiftReportBuilder: shift, cash, cash in / out, sales, per payment method.
--}}
@php
  $report = $this->shiftReport((int) $cashDrawerId);
  $line = 'display:flex;justify-content:space-between;gap:2mm;padding:0.4mm 0;';
  $rule = 'border:0;border-top:1px dashed #000;margin:2mm 0;';
@endphp
@if ($report !== null)
<div data-test="pos-shift-report"
  style="width:100%;box-sizing:border-box;padding:3mm;background:#fff;color:#000;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:11px;line-height:1.35;">
    <p style="text-align:center;font-size:15px;font-weight:700;margin:0;word-break:break-word;">{{ $this->shopName() }}</p>
    <hr style="{{ $rule }}">
    <p style="text-align:center;font-weight:700;margin:0;text-transform:uppercase;">{{ __('Shift report') }}</p>

    <hr style="{{ $rule }}">
    <div style="{{ $line }}"><span>{{ __('Shift') }}</span><span>#{{ $report['id'] }}</span></div>
    @if ($report['opened_at'])
      <div style="{{ $line }}"><span>{{ __('Opened') }}</span><span style="text-align:right;">{{ $report['opened_at'] }}</span></div>
    @endif
    @if ($report['opened_by'])
      <div style="{{ $line }}"><span>{{ __('Opened by') }}</span>
        <span style="text-align:right;">{{ $report['opened_by']['name'] ?? '#' . $report['opened_by']['id'] }}</span></div>
    @endif
    @if ($report['closed_at'])
      <div style="{{ $line }}"><span>{{ __('Closed') }}</span><span style="text-align:right;">{{ $report['closed_at'] }}</span></div>
    @endif
    @if ($report['closed_by'])
      <div style="{{ $line }}"><span>{{ __('Closed by') }}</span>
        <span style="text-align:right;">{{ $report['closed_by']['name'] ?? '#' . $report['closed_by']['id'] }}</span></div>
    @endif

    <hr style="{{ $rule }}">
    <p style="font-weight:700;margin:0 0 1mm;">{{ __('Cash in the till') }}</p>
    <div style="{{ $line }}"><span>{{ __('Starting cash') }}</span><span>{{ price_format($report['opening_cash']) }}</span></div>
    <div style="{{ $line }}"><span>{{ __('Cash sales') }}</span><span>{{ price_format($report['cash_sales']) }}</span></div>
    <div style="{{ $line }}"><span>{{ __('Cash in') }}</span><span>{{ price_format($report['cash_in']) }}</span></div>
    <div style="{{ $line }}"><span>{{ __('Cash out') }}</span><span>-{{ price_format($report['cash_out']) }}</span></div>
    <div style="{{ $line }}"><span>{{ __('Expected cash') }}</span><span>{{ price_format($report['expected_cash']) }}</span></div>
    <div style="{{ $line }}"><span>{{ __('Counted cash') }}</span>
      <span>{{ $report['counted_cash'] === null ? '-' : price_format($report['counted_cash']) }}</span></div>
    @if ($report['difference'] !== null)
      <div style="{{ $line }}font-weight:700;font-size:12px;" data-test="pos-shift-report-difference">
        <span>{{ __('Difference') }}</span><span>{{ $this->shiftSignedMoney($report['difference']) }}</span></div>
    @endif

    @if (count($report['movements']))
      <hr style="{{ $rule }}">
      <p style="font-weight:700;margin:0 0 1mm;">{{ __('Cash in / out') }}</p>
      @foreach ($report['movements'] as $movement)
        <div style="{{ $line }}" data-test="pos-shift-report-movement">
          <span style="word-break:break-word;">{{ $movement['reason'] }}</span>
          <span style="white-space:nowrap;">{{ $movement['type'] === 'out' ? '-' : '+' }}{{ price_format($movement['amount']) }}</span>
        </div>
      @endforeach
    @endif

    <hr style="{{ $rule }}">
    <div style="{{ $line }}"><span>{{ __('Number of sales') }}</span><span>{{ $report['sales_count'] }}</span></div>
    <div style="{{ $line }}font-weight:700;font-size:12px;"><span>{{ __('Sales total') }}</span>
      <span>{{ price_format($report['sales_total']) }}</span></div>

    @if (count($report['non_cash']))
      <hr style="{{ $rule }}">
      <p style="font-weight:700;margin:0 0 0.5mm;">{{ __('Non-cash') }}</p>
      <p style="margin:0 0 1mm;text-transform:none;">{{ __('Not in the till — the provider settles it to your bank account.') }}</p>
      @foreach ($report['non_cash'] as $row)
        <div style="{{ $line }}" data-test="pos-shift-report-non-cash">
          <span>{{ $row['name'] ?? __('Other') }} ({{ $row['count'] }})</span><span>{{ price_format($row['gross']) }}</span>
        </div>
        @if (! empty($row['fee']))
          <div style="{{ $line }}padding-left:2mm;"><span>fee</span><span>{{ price_format($row['fee']) }}</span></div>
          <div style="{{ $line }}padding-left:2mm;"><span>net</span><span>{{ price_format($row['net']) }}</span></div>
        @endif
      @endforeach
    @endif

    <hr style="{{ $rule }}">
    <p style="text-align:center;margin:0;">
      {{ __('Printed') }} {{ now(\App\Models\Tenants\Profile::get()->timezone ?: config('app.timezone'))->translatedFormat('j M Y, H:i') }}
    </p>
</div>
@endif
