<?php

declare(strict_types=1);

namespace App\Services\Fund;

use App\Models\Fund;
use App\Models\FundTransaction;
use App\Services\Pdf\BrowsershotRenderer;
use App\Services\Pdf\KhmerFont;
use App\Services\Pdf\PdfImageEncoder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Fund > Money in & out > PDF: an expense (money out) or income (money in)
 * report of the rows the page's filters keep, newest first, each amount in
 * its fund's own currency, then the total per currency. The fund shows only
 * when the rows come from more than one fund; with All, each row's type and
 * both totals. Landscape A4.
 */
final class FundEntriesPdf
{
    /** A PDF past this many rows is too long to print; narrow the filters. */
    public const MAX_ROWS = 5000;

    public function __construct(
        private readonly TenantContext $context,
        private readonly BrowsershotRenderer $renderer,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $entries  date, for_month, type, fund_no, fund_name, currency, party, remark, amount, amount_usd, amount_khr
     * @param  array<string, float|int|null>  $totals  FundEntryListController::totals()
     * @param  array<string, mixed>  $filters  the page's filters; fund_type_name is the type's label, for the heading only
     */
    public function html(array $entries, array $totals, array $filters): string
    {
        $tenant = $this->context->getOrFail();
        $timezone = $tenant->timezone ?: 'Asia/Phnom_Penh';
        $date = fn (?string $iso) => $iso ? Carbon::parse($iso)->format('d-m-Y') : '';
        $type = $filters['type'] ?? null;

        $scope = array_values(array_filter([
            filled($filters['date_from'] ?? null) || filled($filters['date_to'] ?? null)
                ? __('fund.period').': '.($date($filters['date_from'] ?? null) ?: '…').' – '.($date($filters['date_to'] ?? null) ?: '…') : null,
            filled($filters['for_month'] ?? null) ? __('fund.for_month').': '.Carbon::createFromFormat('Y-m-d', $filters['for_month'].'-01')->format('m-Y') : null,
            filled($filters['fund_id'] ?? null) ? __('fund.fund').': '.(Fund::query()->find((int) $filters['fund_id'])?->name ?? '—') : null,
            filled($filters['fund_type_name'] ?? null) ? __('fund.fund_type').': '.$filters['fund_type_name'] : null,
            filled($filters['search'] ?? null) ? __('fund.search').': '.$filters['search'] : null,
        ]));

        return view('pdf.fund-entries', [
            'tenant' => $tenant,
            'logoDataUri' => PdfImageEncoder::dataUri($tenant->logoPath()),
            'khmerFontRegular' => KhmerFont::dataUri('Regular'),
            'khmerFontBold' => KhmerFont::dataUri('Bold'),
            'title' => match ($type) {
                FundTransaction::IN => __('fund.report_in'),
                FundTransaction::OUT => __('fund.report_out'),
                default => __('fund.report_all'),
            },
            'scope' => $scope,
            'entries' => $entries,
            'totals' => $totals,
            'showIn' => $type !== FundTransaction::OUT,
            'showOut' => $type !== FundTransaction::IN,
            'showType' => ! in_array($type, [FundTransaction::IN, FundTransaction::OUT], true),
            'showFund' => count(array_unique(array_map(fn (array $e) => $e['fund_no'] ?? '', $entries))) > 1,
            'cut' => count($entries) >= self::MAX_ROWS,
            'date' => $date,
            'month' => fn (?string $ym) => $ym ? Carbon::createFromFormat('Y-m-d', $ym.'-01')->format('m-Y') : '',
            'amount' => fn ($v, ?string $currency) => number_format((float) $v, $currency === 'KHR' ? 0 : 2),
            'generatedAt' => now($timezone)->format('d-m-Y H:i'),
        ])->render();
    }

    /** @see html() */
    public function pdf(array $entries, array $totals, array $filters): string
    {
        return $this->renderer->render($this->html($entries, $totals, $filters), 'A4', 10, landscape: true);
    }
}
