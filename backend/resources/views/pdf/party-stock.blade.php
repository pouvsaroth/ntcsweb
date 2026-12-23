<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
@include('pdf.partials.party-stock-style')
</style>
</head>
<body>
    <div class="head">
        @if ($logoDataUri)
            <div class="logo"><img src="{{ $logoDataUri }}" alt=""></div>
        @endif
        <div><h1>{{ $tenant->name }}</h1></div>
        <div class="title">
            <h2>{{ __('party_stock.stock_title') }}</h2>
            <p class="sub">{{ __('party_stock.items_count', ['count' => count($items)]) }}</p>
        </div>
    </div>

    @if (count($items) === 0)
        <p class="empty">{{ __('party_stock.no_items') }}</p>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('party_stock.no') }}</th>
                    <th class="wide">{{ __('party_stock.item') }}</th>
                    <th>{{ __('party_stock.category') }}</th>
                    <th>{{ __('party_stock.unit') }}</th>
                    <th>{{ __('party_stock.received') }}</th>
                    <th>{{ __('party_stock.issued') }}</th>
                    <th>{{ __('party_stock.in_stock') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td class="n">{{ $loop->iteration }}</td>
                        <td>{{ $item['name'] }}@if ($item['status'] !== 'active') <span class="meta">({{ __('party_stock.inactive') }})</span>@endif</td>
                        <td>{{ $item['category'] }}</td>
                        <td>{{ $item['unit'] }}</td>
                        <td class="n">{{ $qty($item['in']) }}</td>
                        <td class="n">{{ $qty($item['out']) }}</td>
                        <td class="n {{ $item['balance'] <= 0 ? 'low' : '' }}"><strong>{{ $qty($item['balance']) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="foot">{{ __('party_stock.printed') }}: {{ $generatedAt }}</p>
</body>
</html>
