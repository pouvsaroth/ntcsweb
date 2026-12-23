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
    .badge { display: inline-block; padding: 0 6px; border-radius: 8px; font-size: 9px; }
    .badge.in { background: #dcfce7; color: #166534; }
    .badge.out { background: #fef3c7; color: #92400e; }
    .meta { color: #6b7280; font-size: 9px; }
    .low { color: #b91c1c; font-weight: bold; }
    h3 { font-size: 12px; margin: 14px 0 4px; }
