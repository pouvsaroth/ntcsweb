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
            <h2>{{ $title }}</h2>
            <p class="sub">{{ __('party_stock.moves_count', ['count' => $moves->count()]) }}</p>
        </div>
    </div>

    @if ($scope)
        <p class="scope">{{ implode('  ·  ', $scope) }}</p>
    @endif

    @if ($moves->isEmpty())
        <p class="empty">{{ __('party_stock.no_moves') }}</p>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th>{{ __('party_stock.no') }}</th>
                    <th>{{ __('party_stock.date') }}</th>
                    @if ($showType)<th>{{ __('party_stock.type') }}</th>@endif
                    <th>{{ $showType ? __('party_stock.person') : ($showIn ? __('party_stock.from') : __('party_stock.to')) }}</th>
                    <th>{{ __('party_stock.purpose') }}</th>
                    <th>{{ __('party_stock.item') }}</th>
                    <th>{{ __('party_stock.quantity') }}</th>
                    <th>{{ __('party_stock.unit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($moves as $move)
                    @foreach ($move->lines as $line)
                        <tr>
                            @if ($loop->first)
                                <td class="n" rowspan="{{ $move->lines->count() }}">{{ $loop->parent->iteration }}</td>
                                <td rowspan="{{ $move->lines->count() }}">{{ $date($move->moved_on->toDateString()) }}</td>
                                @if ($showType)<td rowspan="{{ $move->lines->count() }}"><span class="badge {{ $move->type }}">{{ __('party_stock.type_'.$move->type) }}</span></td>@endif
                                <td rowspan="{{ $move->lines->count() }}">
                                    {{ $move->personName() }}
                                    @php($phone = $move->staff?->phone ?? $move->person_phone)
                                    @if ($phone || $move->person_place)<span class="meta" style="display:block">{{ implode(' · ', array_filter([$phone, $move->person_place])) }}</span>@endif
                                </td>
                                <td rowspan="{{ $move->lines->count() }}">{{ $move->purpose }}@if ($move->note)<span class="meta" style="display:block">{{ $move->note }}</span>@endif</td>
                            @endif
                            <td>{{ $line->item?->name }}@if ($line->note)<span class="meta"> · {{ $line->note }}</span>@endif</td>
                            <td class="n">{{ $qty($line->quantity) }}</td>
                            <td>{{ $line->item?->unit }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
        @if ($cut)
            <p class="note">{{ __('party_stock.pdf_cut', ['count' => $moves->count()]) }}</p>
        @endif

        <h3>{{ __('party_stock.total_by_item') }}</h3>
        <table class="grid" style="width: 60%">
            <thead>
                <tr>
                    <th>{{ __('party_stock.item') }}</th>
                    @if ($showIn)<th>{{ __('party_stock.received') }}</th>@endif
                    @if ($showOut)<th>{{ __('party_stock.issued') }}</th>@endif
                    <th>{{ __('party_stock.unit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($totals as $t)
                    <tr>
                        <td>{{ $t['name'] }}</td>
                        @if ($showIn)<td class="n"><strong>{{ $qty($t['in']) }}</strong></td>@endif
                        @if ($showOut)<td class="n"><strong>{{ $qty($t['out']) }}</strong></td>@endif
                        <td>{{ $t['unit'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="foot">{{ __('party_stock.printed') }}: {{ $generatedAt }}</p>
</body>
</html>
