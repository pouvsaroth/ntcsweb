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
    .head { display: table; width: 100%; border-bottom: 2px solid #1f2937; padding-bottom: 6px; margin-bottom: 10px; }
    .head > div { display: table-cell; vertical-align: middle; }
    .head .logo { width: 56px; }
    .head .logo img { width: 48px; height: 48px; object-fit: contain; }
    .head h1 { font-size: 14px; margin: 0; }
    .head .title { text-align: right; }
    .head h2 { font-size: 15px; margin: 0; }
    .head .period { color: #6b7280; margin: 2px 0 0; }
    h3 { font-size: 12px; margin: 12px 0 4px; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid thead { display: table-header-group; }
    table.grid tr { page-break-inside: avoid; }
    table.grid th, table.grid td { border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: top; }
    table.grid th { background: #f3f4f6; font-weight: bold; text-align: center; }
    table.grid td.n { text-align: right; white-space: nowrap; width: 22%; }
    table.grid td.no { text-align: center; width: 6%; }
    table.grid tr.total td { background: #f9fafb; font-weight: bold; }
    .none { color: #6b7280; text-align: center; }
    .green { color: #15803d; }
    .red { color: #b91c1c; }
    table.summary { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
    table.summary td { border: 1px solid #d1d5db; padding: 5px 8px; }
    table.summary td.n { text-align: right; white-space: nowrap; width: 22%; }
    table.summary tr.net td { font-size: 12px; font-weight: bold; }
    table.summary tr.net.profit td { background: #f0fdf4; }
    table.summary tr.net.loss td { background: #fef2f2; }
    .foot { margin-top: 8px; color: #6b7280; font-size: 9px; }
</style>
</head>
<body>
    <div class="head">
        @if ($logoDataUri)
            <div class="logo"><img src="{{ $logoDataUri }}" alt=""></div>
        @endif
        <div><h1>{{ $tenant->name }}</h1></div>
        <div class="title">
            <h2>{{ __('income_expense.title') }}</h2>
            <p class="period">{{ __('income_expense.period') }}: {{ $from ?? '…' }} – {{ $to ?? '…' }}</p>
        </div>
    </div>

    @foreach (['income' => 'green', 'expenses' => 'red'] as $section => $tone)
        @php($part = $report[$section])
        <h3>{{ __('income_expense.'.$section) }}</h3>
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('income_expense.no') }}</th>
                    <th>{{ __('income_expense.account') }}</th>
                    <th>USD</th>
                    <th>KHR</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($part['lines'] as $i => $line)
                    <tr>
                        <td class="no">{{ $i + 1 }}</td>
                        <td>@if ($line['code']){{ $line['code'] }} — @endif{{ $line['name'] }}</td>
                        <td class="n">{{ $usd($line['usd']) }}</td>
                        <td class="n">{{ $khr($line['khr']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="none">{{ __('income_expense.none') }}</td></tr>
                @endforelse
                <tr class="total">
                    <td colspan="2">{{ __('income_expense.total_'.$section) }}</td>
                    <td class="n {{ $tone }}">{{ $usd($part['total_usd']) }}</td>
                    <td class="n {{ $tone }}">{{ $khr($part['total_khr']) }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <table class="summary">
        <tr>
            <td>{{ __('income_expense.total_income') }}</td>
            <td class="n green">{{ $usd($report['income']['total_usd']) }}</td>
            <td class="n green">{{ $khr($report['income']['total_khr']) }}</td>
        </tr>
        <tr>
            <td>{{ __('income_expense.total_expenses') }}</td>
            <td class="n red">{{ $usd($report['expenses']['total_usd']) }}</td>
            <td class="n red">{{ $khr($report['expenses']['total_khr']) }}</td>
        </tr>
        <tr class="net {{ $report['is_profit'] ? 'profit' : 'loss' }}">
            <td>{{ $report['is_profit'] ? __('income_expense.net_profit') : __('income_expense.net_loss') }}</td>
            <td class="n {{ $report['is_profit'] ? 'green' : 'red' }}">{{ $usd(abs($report['net_usd'])) }}</td>
            <td class="n {{ $report['is_profit'] ? 'green' : 'red' }}">{{ $khr(abs($report['net_khr'])) }}</td>
        </tr>
    </table>

    <p class="foot">{{ __('income_expense.generated') }}: {{ $generatedAt }}</p>
</body>
</html>
