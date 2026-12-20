<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    {{-- Noto Sans Khmer as data URIs, same reason as invoice.blade.php. --}}
    @font-face { font-family: 'Noto Sans Khmer'; font-weight: normal; src: url('{{ $khmerFontRegular }}'); }
    @font-face { font-family: 'Noto Sans Khmer'; font-weight: bold; src: url('{{ $khmerFontBold }}'); }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'Noto Sans Khmer', DejaVu Sans, sans-serif; font-size: 10px; color: #111827; }
    .head { display: table; width: 100%; border-bottom: 2px solid #1f2937; padding-bottom: 6px; margin-bottom: 8px; }
    .head > div { display: table-cell; vertical-align: middle; }
    .head .logo { width: 56px; }
    .head .logo img { width: 48px; height: 48px; object-fit: contain; }
    .head h1 { font-size: 14px; margin: 0; }
    .head .title { text-align: right; }
    .head h2 { font-size: 15px; margin: 0; }
    .head .sub { color: #6b7280; margin: 2px 0 0; }
    .scope { margin: 0 0 2px; color: #374151; }
    .note { margin: 0 0 8px; color: #6b7280; font-size: 9px; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid thead { display: table-header-group; }
    table.grid tr { page-break-inside: avoid; }
    table.grid th, table.grid td { border: 1px solid #d1d5db; padding: 4px 6px; }
    table.grid th { background: #f3f4f6; font-weight: bold; text-align: center; }
    table.grid td.n { text-align: right; white-space: nowrap; }
    table.grid td.c { text-align: center; white-space: nowrap; }
    table.grid tr.who td { background: #eef2ff; font-weight: bold; }
    table.grid tr.who .meta { font-weight: normal; color: #4b5563; }
    .meta { color: #6b7280; }
    table.grid tr.sum td { background: #f9fafb; font-weight: bold; }
    .partly_paid { color: #b45309; }
    .paid { color: #15803d; }
    .unpaid { color: #b91c1c; }
    .grand { margin-top: 10px; width: 50%; margin-left: auto; border-collapse: collapse; }
    .grand td { border: 1px solid #d1d5db; padding: 5px 8px; font-weight: bold; }
    .grand td.n { text-align: right; }
    h3 { font-size: 12px; margin: 16px 0 2px; page-break-after: avoid; }
    .reconcile { margin-top: 8px; width: 70%; margin-left: auto; border-collapse: collapse; page-break-inside: avoid; }
    .reconcile th, .reconcile td { border: 1px solid #d1d5db; padding: 4px 8px; }
    .reconcile th { background: #f3f4f6; }
    .reconcile td.n { text-align: right; white-space: nowrap; }
    .reconcile tr.all td { font-weight: bold; }
    .empty { margin: 16px 0; text-align: center; color: #6b7280; }
    .foot { margin-top: 6px; color: #6b7280; font-size: 9px; }
</style>
</head>
<body>
    <div class="head">
        @if ($logoDataUri)
            <div class="logo"><img src="{{ $logoDataUri }}" alt=""></div>
        @endif
        <div><h1>{{ $tenant->name }}</h1></div>
        <div class="title">
            <h2>{{ __('fund_report.'.$show.'_duty_title') }}</h2>
            <p class="sub">{{ __('fund_report.period') }}: {{ $period }}</p>
        </div>
    </div>

    @if ($scope)
        <p class="scope">{{ implode('  ·  ', $scope) }}</p>
    @endif
    <p class="note">{{ __('fund_report.from_start') }} {{ __('fund_report.providers', ['count' => count($providers)]) }}</p>

    @if (count($providers) === 0)
        <p class="empty">{{ __('fund_report.none_'.$show) }}</p>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('fund_report.no') }}</th>
                    <th>{{ __('fund_report.month') }}</th>
                    <th>{{ __('fund_report.fund') }}</th>
                    <th>{{ __('fund_report.due') }}</th>
                    <th>{{ __('fund_report.given') }}</th>
                    <th>{{ __('fund_report.paid_on') }}</th>
                    <th>{{ __('fund_report.owes') }}</th>
                    <th>{{ __('fund_report.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($providers as $p)
                    <tr class="who">
                        <td colspan="8">
                            {{ $loop->iteration }}. {{ $p['name'] }}
                            <span class="meta">
                                @if ($p['code']) · {{ $p['code'] }}@endif
                                @if ($p['phone']) · {{ $p['phone'] }}@endif
                                · {{ __('fund_report.months', ['count' => count($p['rows'])]) }}
                            </span>
                        </td>
                    </tr>
                    @foreach ($p['rows'] as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td class="c">{{ $label($row['month']) }}</td>
                            <td>{{ $row['fund_name'] }}</td>
                            <td class="n">{{ $money($row['due'], $row['currency']) }}</td>
                            <td class="n">@if ($row['given'] > 0)<strong>{{ $money($row['given'], $row['currency']) }}</strong>@endif</td>
                            <td class="c">{{ $row['given'] > 0 ? $date($row['paid_on'] ?? null) : '' }}</td>
                            <td class="n">@if ($row['owes'] > 0)<strong>{{ $money($row['owes'], $row['currency']) }}</strong>@endif</td>
                            <td class="c {{ $row['status'] }}">{{ __('fund_report.status_'.$row['status']) }}</td>
                        </tr>
                    @endforeach
                    @foreach ($p['totals'] as $currency => $sum)
                        <tr class="sum">
                            <td colspan="4" class="n">{{ __('fund_report.provider_total') }} — {{ $p['name'] }}</td>
                            <td class="n paid">@if (in_array('given', $sums)){{ $money($sum['given'], $currency) }}@endif</td>
                            <td></td>
                            <td class="n unpaid">@if (in_array('owes', $sums)){{ $money($sum['owes'], $currency) }}@endif</td>
                            <td></td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <table class="grand">
            @foreach ($totals as $total)
                @if (in_array('given', $sums))
                    <tr>
                        <td>{{ __('fund_report.grand_total_paid') }} ({{ $total['currency'] }})</td>
                        <td class="n paid">{{ $money($total['given'], $total['currency']) }}</td>
                    </tr>
                @endif
                @if (in_array('owes', $sums))
                    <tr>
                        <td>{{ __('fund_report.grand_total') }} ({{ $total['currency'] }})</td>
                        <td class="n unpaid">{{ $money($total['owes'], $total['currency']) }}</td>
                    </tr>
                @endif
            @endforeach
        </table>
    @endif

    @if ($notCounted !== null)
        <h3>{{ __('fund_report.not_counted_title') }}</h3>
        <p class="note">{{ __('fund_report.not_counted_note') }}</p>
        @if (count($notCounted['rows']) === 0)
            <p class="note">{{ __('fund_report.not_counted_none') }}</p>
        @else
            <table class="grid">
                <thead>
                    <tr>
                        <th>{{ __('fund_report.no') }}</th>
                        <th>{{ __('fund_report.date') }}</th>
                        <th>{{ __('fund_report.month') }}</th>
                        <th>{{ __('fund_report.fund') }}</th>
                        <th>{{ __('fund_report.provided_by') }}</th>
                        <th>{{ __('fund_report.amount') }}</th>
                        <th>{{ __('fund_report.reason') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($notCounted['rows'] as $row)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td class="c">{{ $date($row['date']) }}</td>
                            <td class="c">{{ $label($row['month']) }}</td>
                            <td>{{ $row['fund_name'] }}</td>
                            <td>{{ $row['giver'] }}@if ($row['remark'])<span class="meta"> · {{ $row['remark'] }}</span>@endif</td>
                            <td class="n"><strong>{{ $money($row['amount'], $row['currency']) }}</strong></td>
                            <td>{{ __('fund_report.reasons.'.$row['reason']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <table class="reconcile">
            <tr>
                <th></th>
                @foreach ($notCounted['totals'] as $t)<th>{{ $t['currency'] }}</th>@endforeach
            </tr>
            <tr>
                <td>{{ __('fund_report.counted_in_duty') }}</td>
                @foreach ($notCounted['totals'] as $t)<td class="n paid">{{ $money($t['counted'], $t['currency']) }}</td>@endforeach
            </tr>
            <tr>
                <td>+ {{ __('fund_report.not_counted_total') }}</td>
                @foreach ($notCounted['totals'] as $t)<td class="n">{{ $money($t['not_counted'], $t['currency']) }}</td>@endforeach
            </tr>
            <tr class="all">
                <td>= {{ __('fund_report.all_money_in') }}</td>
                @foreach ($notCounted['totals'] as $t)<td class="n">{{ $money($t['all'], $t['currency']) }}</td>@endforeach
            </tr>
        </table>
    @endif

    <p class="foot">{{ __('fund_report.generated') }}: {{ $generatedAt }}</p>
</body>
</html>
