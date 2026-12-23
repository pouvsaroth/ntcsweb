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
    .scope { margin: 0 0 8px; color: #374151; }
    table.grid { width: 100%; border-collapse: collapse; font-size: 11px; }
    table.grid thead { display: table-header-group; }
    table.grid tfoot { display: table-row-group; }
    table.grid tr { page-break-inside: avoid; }
    table.grid th, table.grid td { border: 1px solid #9ca3af; padding: 5px 6px; vertical-align: top; }
    table.grid th { font-weight: bold; text-align: left; }
    table.grid th.wide { width: 38%; }
    table.grid td.n { text-align: right; white-space: nowrap; }
    table.grid tr.total td { border-left: none; border-right: none; font-weight: bold; }
    table.grid tr.total td.label { text-align: right; }
    table.grid tr.total td.mark { background: #ffff00; }
    .in { color: #15803d; }
    .out { color: #b45309; }
    .note { color: #b45309; margin: 6px 0 0; }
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
            <h2>{{ $title }}</h2>
            <p class="sub">{{ __('fund.entries_count', ['count' => $totals['count'] ?? count($entries)]) }}</p>
        </div>
    </div>

    @if ($scope)
        <p class="scope">{{ implode('  ·  ', $scope) }}</p>
    @endif

    @php($cols = 5 + ($showType ? 1 : 0) + ($showFund ? 1 : 0))
    @if (count($entries) === 0)
        <p class="empty">{{ __('fund.none') }}</p>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('fund.no') }}</th>
                    <th>{{ __('fund.date') }}</th>
                    <th>{{ __('fund.for_month') }}</th>
                    @if ($showType)<th>{{ __('fund.type') }}</th>@endif
                    @if ($showFund)<th>{{ __('fund.fund') }}</th>@endif
                    <th class="wide">{{ __('fund.party') }}</th>
                    <th>{{ __('fund.remark') }}</th>
                    <th>{{ __('fund.amount') }}</th>
                    <th>{{ __('fund.currency') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $e)
                    <tr>
                        <td class="n">{{ $loop->iteration }}</td>
                        <td>{{ $date($e['date']) }}</td>
                        <td>{{ $month($e['for_month']) }}</td>
                        @if ($showType)<td class="{{ $e['type'] }}">{{ $e['type'] === 'in' ? __('fund.money_in') : __('fund.money_out') }}</td>@endif
                        @if ($showFund)<td>{{ $e['fund_name'] }}</td>@endif
                        <td>{{ $e['party'] }}</td>
                        <td>{{ $e['remark'] }}</td>
                        <td class="n">{{ $amount($e['amount'], $e['currency']) }}</td>
                        <td>{{ $e['currency'] }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @foreach (array_filter(['in' => $showIn, 'out' => $showOut]) as $key => $_)
                    @foreach ($totals["{$key}_by_currency"] ?? [] as $currency => $sum)
                        <tr class="total">
                            <td colspan="{{ $cols }}" class="label">{{ $showType ? __('fund.total_'.$key) : '' }}</td>
                            <td class="n mark">{{ $amount($sum, $currency) }}</td>
                            <td class="mark">{{ $currency }}</td>
                        </tr>
                    @endforeach
                @endforeach
                @if ($showType)
                    @foreach (array_unique([...array_keys($totals['in_by_currency'] ?? []), ...array_keys($totals['out_by_currency'] ?? [])]) as $currency)
                        <tr class="total">
                            <td colspan="{{ $cols }}" class="label">{{ __('fund.left') }}</td>
                            <td class="n">{{ $amount(($totals['in_by_currency'][$currency] ?? 0) - ($totals['out_by_currency'][$currency] ?? 0), $currency) }}</td>
                            <td>{{ $currency }}</td>
                        </tr>
                    @endforeach
                @endif
            </tfoot>
        </table>
        @if ($cut)
            <p class="note">{{ __('fund.pdf_cut', ['count' => count($entries)]) }}</p>
        @endif
    @endif

    <p class="foot">{{ __('fund.printed') }}: {{ $generatedAt }}</p>
</body>
</html>
