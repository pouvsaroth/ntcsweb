<!DOCTYPE html>
<html lang="km">
<head>
<meta charset="utf-8">
<style>
    {{-- Bundled Khmer font, as data URIs — see pdf/receipt.blade.php. --}}
    @font-face { font-family: 'Noto Sans Khmer'; font-style: normal; font-weight: normal; src: url('{{ $khmerFontRegular }}'); }
    @font-face { font-family: 'Noto Sans Khmer'; font-style: normal; font-weight: bold; src: url('{{ $khmerFontBold }}'); }
    body { font-family: 'Noto Sans Khmer', DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.6; color: #000; margin: 0; }
    .page + .page { page-break-before: always; }
    .top { position: relative; min-height: 68px; text-align: center; }
    .top img { position: absolute; left: 0; top: 0; max-height: 68px; max-width: 110px; }
    .top .party { font-size: 20px; font-weight: bold; padding: 0 115px; }
    .top .motto { font-size: 11px; font-weight: bold; padding: 0 115px; }
    .left { margin: 4px 0 6px; font-weight: bold; }
    .left p { margin: 0; }
    .left p:last-child { font-weight: normal; }
    .title { text-align: center; margin: 2px 0; font-size: 15px; font-weight: bold; }
    .title.small { font-size: 12px; }
    .subject { font-size: 13px; font-weight: bold; margin: 6px 0; }
    table.list { width: calc(100% - 2px); border-collapse: collapse; margin: 8px 1px 0; } /* 1px each side: the outer borders would be cut off */
    table.list th, table.list td { border: 1px solid #000; padding: 3px 4px; text-align: center; overflow-wrap: anywhere; }
    table.list th { background: #f2f2f2; white-space: pre-line; }
    table.list td.text { text-align: left; }
    table.list .keep { white-space: nowrap; overflow-wrap: normal; } /* No., gender and birth date stay on one line */
    table.list.wide { font-size: 9px; }
    table.list.wide th, table.list.wide td { padding: 3px 2px; }
    table.list tr { page-break-inside: avoid; }
    table.list td { height: 18px; }
    table.totals { border-collapse: collapse; margin: 6px 0 0 5%; }
    table.totals td { border: 1px solid #000; padding: 2px 14px; text-align: center; }
    .notes { margin-top: 10px; }
    .notes div { border-bottom: 1px dotted #000; height: 20px; }
    table.signs { width: 100%; border-collapse: collapse; margin-top: 12px; page-break-inside: avoid; table-layout: fixed; }
    table.signs td { text-align: center; height: 20px; padding: 0 4px; }
    table.signs tr.bold td { font-weight: bold; }
</style>
</head>
<body>
@foreach($sheets as $sheet)
<div class="page">
    <div class="top">
        @if($logoDataUri)<img src="{{ $logoDataUri }}" alt="">@endif
        <div class="party">{{ $partyName }}</div>
        @if($motto)<div class="motto">{{ $motto }}</div>@endif
    </div>
    <div class="left">
        @foreach($sheet['left'] as $text)<p>{{ $text }}</p>@endforeach
    </div>
    <div class="title">{{ $sheet['titles'][0] }}</div>
    <div class="title {{ $sheet['subject'] === null ? 'small' : '' }}">{{ $sheet['titles'][1] }}</div>
    @if($sheet['subject'] !== null)<div class="subject">{{ $sheet['subject'] }}</div>@endif

    @php $total = array_sum($sheet['widths']); @endphp
    <table class="list {{ count($sheet['widths']) > 10 ? 'wide' : '' }}">
        <colgroup>@foreach($sheet['widths'] as $width)<col style="width: {{ round($width / $total * 100, 2) }}%">@endforeach</colgroup>
        <thead>
            @foreach($sheet['head'] as $row)
            <tr>@foreach($row as $i => [$text, $colspan, $rowspan])<th class="{{ $i === 0 ? 'keep' : '' }}" colspan="{{ $colspan }}" rowspan="{{ $rowspan }}">{{ $text }}</th>@endforeach</tr>
            @endforeach
        </thead>
        <tbody>
            @foreach($sheet['rows'] as $row)
            <tr>@foreach($row as $i => $value)<td class="{{ in_array($i, $sheet['text'], true) ? 'text' : (in_array($i, [0, 2, 3], true) ? 'keep' : '') }}">{{ $value }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>

    @if($sheet['totals'])
    <table class="totals">
        @foreach($sheet['totals'] as [$label, $value])<tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>@endforeach
    </table>
    @endif

    @if($sheet['notes'])
    <div class="notes">@for($i = 0; $i < $sheet['notes']; $i++)<div></div>@endfor</div>
    @endif

    <table class="signs">
        @foreach($sheet['signs'] as [$left, $right, $middle, $bold])
        <tr class="{{ $bold ? 'bold' : '' }}">
            @if($middle !== null)<td colspan="2">{{ $middle }}</td>@else<td>{{ $left }}</td><td>{{ $right }}</td>@endif
        </tr>
        @endforeach
    </table>
</div>
@endforeach
</body>
</html>
