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
    .head .asof { color: #6b7280; margin: 2px 0 0; }
    .who { font-size: 12px; font-weight: bold; margin: 0 0 2px; }
    .line { margin: 0 0 2px; color: #374151; }
    .notes { margin: 4px 0 0; color: #6b7280; }
    .status { display: inline-block; padding: 1px 8px; border-radius: 9px; font-size: 9px; background: #dcfce7; color: #166534; }
    .status.closed { background: #f3f4f6; color: #374151; }
    .totals { display: table; width: 100%; margin: 10px 0; border: 1px solid #e5e7eb; }
    .totals > div { display: table-cell; width: 33.3%; padding: 6px 8px; }
    .totals .label { color: #6b7280; }
    .totals .usd { font-size: 12px; font-weight: bold; }
    .totals .khr, .sub { color: #6b7280; font-size: 9px; font-weight: normal; }
    .green { color: #15803d; }
    .amber { color: #b45309; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid thead { display: table-header-group; }
    table.grid tr { page-break-inside: avoid; }
    table.grid th, table.grid td { border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: top; }
    table.grid th { background: #f3f4f6; font-weight: bold; text-align: center; }
    table.grid td.n { text-align: right; white-space: nowrap; }
    table.grid td.c { text-align: center; white-space: nowrap; }
    .sub { display: block; }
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
            <h2>{{ __('savings_statement.title') }}</h2>
            <p class="asof">{{ __('savings_statement.as_of', ['date' => $asOf]) }}</p>
        </div>
    </div>

    <p class="who">
        {{ $account['customer']['name'] ?? '—' }}@if (! empty($account['customer']['code'])) ({{ $account['customer']['code'] }})@endif
        @if (! empty($account['customer']['phone'])) · {{ $account['customer']['phone'] }}@endif
        <span class="status {{ $account['status'] }}">{{ __('savings_statement.statuses.'.$account['status']) }}</span>
    </p>
    <p class="line">{{ __('savings_statement.account_line', ['no' => $account['account_no'], 'currency' => $account['currency'], 'date' => $date($account['opened_on'])]) }}</p>
    @if (! empty($account['notes']))
        <p class="notes">{{ $account['notes'] }}</p>
    @endif

    <div class="totals">
        <div>
            <div class="label">{{ __('savings_statement.deposited') }}</div>
            <div class="usd green">{{ $usd($account['total_in_usd'] ?? null) }}</div>
            <div class="khr">{{ $khr($account['total_in_khr'] ?? null) }}</div>
        </div>
        <div>
            <div class="label">{{ __('savings_statement.withdrawn') }}</div>
            <div class="usd amber">{{ $usd($account['total_out_usd'] ?? null) }}</div>
            <div class="khr">{{ $khr($account['total_out_khr'] ?? null) }}</div>
        </div>
        <div>
            <div class="label">{{ __('savings_statement.balance') }}</div>
            <div class="usd">{{ $usd($account['balance_usd'] ?? null) }}</div>
            <div class="khr">{{ $khr($account['balance_khr'] ?? null) }}</div>
        </div>
    </div>

    @if (count($entries) === 0)
        <p class="empty">{{ __('savings_statement.no_entries') }}</p>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('savings_statement.date') }}</th>
                    <th>{{ __('savings_statement.type') }}</th>
                    <th>{{ __('savings_statement.remark') }}</th>
                    <th>{{ __('savings_statement.in') }}</th>
                    <th>{{ __('savings_statement.out') }}</th>
                    <th>{{ __('savings_statement.balance') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    @php($out = $entry['type'] === 'withdrawal')
                    <tr>
                        <td class="c">{{ $date($entry['transacted_on']) }}</td>
                        <td class="c">{{ __('savings_statement.types.'.$entry['type']) }}</td>
                        <td>{{ $entry['remark'] }}</td>
                        <td class="n green">@unless ($out){{ $usd($entry['amount_usd']) }}<span class="sub">{{ $khr($entry['amount_khr']) }}</span>@endunless</td>
                        <td class="n amber">@if ($out){{ $usd($entry['amount_usd']) }}<span class="sub">{{ $khr($entry['amount_khr']) }}</span>@endif</td>
                        <td class="n"><strong>{{ $usd($entry['balance_usd']) }}</strong><span class="sub">{{ $khr($entry['balance_khr']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="foot">{{ __('savings_statement.generated') }}: {{ $generatedAt }}</p>
</body>
</html>
