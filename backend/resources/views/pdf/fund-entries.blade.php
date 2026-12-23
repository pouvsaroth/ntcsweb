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
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid thead { display: table-header-group; }
    table.grid tr { page-break-inside: avoid; }
    table.grid th, table.grid td { border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: top; }
    table.grid th { background: #f3f4f6; font-weight: bold; text-align: center; }
    table.grid td.n { text-align: right; white-space: nowrap; }
    table.grid td.c { text-align: center; white-space: nowrap; }
    table.grid .meta { display: block; color: #6b7280; font-size: 9px; }
    .in { color: #15803d; }
    .out { color: #b45309; }
    table.sum { margin-top: 10px; width: 55%; margin-left: auto; border-collapse: collapse; page-break-inside: avoid; }
    table.sum th, table.sum td { border: 1px solid #d1d5db; padding: 5px 8px; }
    table.sum th { background: #f3f4f6; }
    table.sum td.n { text-align: right; white-space: nowrap; font-weight: bold; }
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

    @if (count($entries) === 0)
        <p class="empty">{{ __('fund.none') }}</p>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('fund.no') }}</th>
                    <th>{{ __('fund.date') }}</th>
                    <th>{{ __('fund.for_month') }}</th>
                    <th>{{ __('fund.fund') }}</th>
                    <th>{{ __('fund.party') }}</th>
                    <th>{{ __('fund.remark') }}</th>
                    @if ($showIn)<th>{{ __('fund.money_in') }}</th>@endif
                    @if ($showOut)<th>{{ __('fund.money_out') }}</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $e)
                    @php($isIn = $e['type'] === 'in')
                    @php($main = $e['currency'] === 'KHR' ? $khr($e['amount_khr']) : $usd($e['amount_usd']))
                    @php($other = $e['currency'] === 'KHR' ? $usd($e['amount_usd']) : $khr($e['amount_khr']))
                    <tr>
                        <td class="c">{{ $loop->iteration }}</td>
                        <td class="c">{{ $date($e['date']) }}</td>
                        <td class="c">{{ $month($e['for_month']) }}</td>
                        <td>{{ $e['fund_name'] }}<span class="meta">{{ $e['fund_no'] }} · {{ $e['currency'] }}</span></td>
                        <td>{{ $e['party'] }}</td>
                        <td>{{ $e['remark'] }}</td>
                        @if ($showIn)<td class="n in">@if ($isIn)<strong>{{ $main }}</strong><span class="meta">{{ $other }}</span>@endif</td>@endif
                        @if ($showOut)<td class="n out">@unless ($isIn)<strong>{{ $main }}</strong><span class="meta">{{ $other }}</span>@endunless</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($cut)
            <p class="note">{{ __('fund.pdf_cut', ['count' => count($entries)]) }}</p>
        @endif
    @endif

    <table class="sum">
        <tr><th></th><th>USD</th><th>KHR</th></tr>
        @if ($showIn)
            <tr>
                <td>{{ __('fund.total_in') }} ({{ __('fund.entries_count', ['count' => $totals['in_count'] ?? 0]) }})</td>
                <td class="n in">{{ $usd($totals['in_usd'] ?? null) }}</td>
                <td class="n in">{{ $khr($totals['in_khr'] ?? null) }}</td>
            </tr>
        @endif
        @if ($showOut)
            <tr>
                <td>{{ __('fund.total_out') }} ({{ __('fund.entries_count', ['count' => $totals['out_count'] ?? 0]) }})</td>
                <td class="n out">{{ $usd($totals['out_usd'] ?? null) }}</td>
                <td class="n out">{{ $khr($totals['out_khr'] ?? null) }}</td>
            </tr>
        @endif
        @if ($showIn && $showOut)
            @php($left = fn (string $c) => ($totals["in_{$c}"] ?? null) === null || ($totals["out_{$c}"] ?? null) === null ? null : $totals["in_{$c}"] - $totals["out_{$c}"])
            <tr>
                <td>{{ __('fund.left') }}</td>
                <td class="n">{{ $usd($left('usd')) }}</td>
                <td class="n">{{ $khr($left('khr')) }}</td>
            </tr>
        @endif
    </table>
    @if (in_array(null, [$showIn ? $totals['in_usd'] ?? null : 0, $showOut ? $totals['out_usd'] ?? null : 0], true) && count($entries) > 0)
        <p class="note">{{ __('fund.no_rate') }}</p>
    @endif

    <p class="foot">{{ __('fund.printed') }}: {{ $generatedAt }}</p>
</body>
</html>
