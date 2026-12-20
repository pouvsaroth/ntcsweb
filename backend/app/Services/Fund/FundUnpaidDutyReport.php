<?php

declare(strict_types=1);

namespace App\Services\Fund;

use App\Models\Fund;
use App\Models\FundProvider;
use App\Models\FundProviderDuty;
use App\Models\FundTransaction;
use App\Services\Pdf\BrowsershotRenderer;
use App\Services\Pdf\KhmerFont;
use App\Services\Pdf\PdfImageEncoder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Fund > Reports > Unpaid duty: one row per duty provider per month they
 * did not fully give their duty amount (Fund > Providers > duties), up to
 * this month. Only money in to the duty's own fund counts, under its
 * "For month" (or the month of its date when saved without one).
 */
final class FundUnpaidDutyReport
{
    /** At most this many months. */
    public const MAX_MONTHS = 24;

    public const UNPAID = 'unpaid';

    public const PARTLY_PAID = 'partly_paid';

    /** What the PDF lists (pdf()): who still owes, who has paid in full, or both. */
    public const SHOW_UNPAID = 'unpaid';

    public const SHOW_PAID = 'paid';

    public const SHOW_ALL = 'all';

    public const SHOWS = [self::SHOW_UNPAID, self::SHOW_PAID, self::SHOW_ALL];

    /** Only with include_paid (Money in): given in full, so not owed. */
    public const PAID = 'paid';

    public function __construct(
        private readonly TenantContext $context,
        private readonly BrowsershotRenderer $renderer,
    ) {}

    /**
     * @param  array{from_month?: string|null, to_month?: string|null, fund_type?: string|null, fund_id?: int|string|null, fund_provider_id?: int|string|null, include_future?: bool|string|null, include_paid?: bool|string|null}  $filters
     *                                                                                                                                                                                                                                        from_month defaults to the first duty's month; to_month to this month (never later). fund_type: a FUND_TYPE code.
     * @return array{from_month: string, to_month: string, rows: list<array<string, mixed>>, totals: list<array<string, mixed>>}
     */
    public function build(array $filters): array
    {
        $current = Carbon::now($this->context->get()?->timezone ?: 'Asia/Phnom_Penh')->startOfMonth();
        $duties = $this->duties($filters);

        $to = filled($filters['to_month'] ?? null) ? Carbon::createFromFormat('Y-m-d', $filters['to_month'].'-01')->startOfMonth() : $current->copy();
        // Later months are not owed yet — unless asked for, as Money in does
        // when it lists who still owes for a month paid in advance.
        if ($to->gt($current) && empty($filters['include_future'])) {
            $to = $current->copy();
        }
        $firstDuty = $duties->min(fn (FundProviderDuty $d) => $d->from_month->format('Y-m'));
        $from = Carbon::createFromFormat('Y-m-d', ($filters['from_month'] ?? null ?: $firstDuty ?? $to->format('Y-m')).'-01')->startOfMonth();
        if ($from->gt($to)) {
            $from = $to->copy();
        }
        if ($from->diffInMonths($to) >= self::MAX_MONTHS) {
            $from = $to->copy()->subMonths(self::MAX_MONTHS - 1);
        }

        $months = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        $given = $this->given($duties->pluck('fund_provider_id')->unique()->all(), $from, $to);
        // Money in lists every duty provider, the paid ones too (shown, not editable).
        $includePaid = ! empty($filters['include_paid']);

        $rows = [];
        foreach ($duties as $duty) {
            if ($duty->fund === null || $duty->provider === null) {
                continue;
            }
            foreach ($months as $m) {
                if (! $duty->covers($m)) {
                    continue;
                }
                $due = (float) $duty->amount;
                $key = $duty->fund_provider_id.'|'.$duty->fund_id.'|'.$m;
                $paid = $given[$key]['amount'] ?? 0.0;
                $owes = round($due - $paid, 2);
                if ($owes <= 0.005 && ! $includePaid) {
                    continue;
                }
                $rows[] = [
                    'month' => $m,
                    'duty_id' => $duty->id,
                    'provider_id' => $duty->fund_provider_id,
                    'code' => $duty->provider->code,
                    'name' => $duty->provider->name,
                    'phone' => $duty->provider->phone,
                    'fund_id' => $duty->fund_id,
                    'fund_name' => $duty->fund->name,
                    'currency' => (string) $duty->fund->currency,
                    'due' => $due,
                    'given' => round($paid, 2),
                    'owes' => max($owes, 0.0),
                    'status' => $owes <= 0.005 ? self::PAID : ($paid > 0.005 ? self::PARTLY_PAID : self::UNPAID),
                    // A money in of 0 is saved for this month, its amount still to be filled in (edit it).
                    'waiting' => ($given[$key]['zeros'] ?? 0) > 0,
                    'paid_on' => $given[$key]['paid_on'] ?? null,
                ];
            }
        }

        usort($rows, fn ($a, $b) => [$a['month'], $a['name'], $a['fund_name']] <=> [$b['month'], $b['name'], $b['fund_name']]);

        $totals = [];
        foreach ($rows as $row) {
            if ($row['status'] === self::PAID) {
                continue; // listed for Money in only; nothing owed
            }
            $t = &$totals[$row['currency']];
            $t ??= ['currency' => $row['currency'], 'owes' => 0.0, 'rows' => 0, 'providers' => []];
            $t['owes'] += $row['owes'];
            $t['rows']++;
            $t['providers'][$row['provider_id']] = true;
            unset($t);
        }
        uksort($totals, fn ($a, $b) => ($a === 'USD' ? 0 : 1) <=> ($b === 'USD' ? 0 : 1) ?: strcmp($a, $b));

        return [
            'from_month' => $from->format('Y-m'),
            'to_month' => $to->format('Y-m'),
            'rows' => $rows,
            'totals' => array_values(array_map(fn ($t) => [
                'currency' => $t['currency'],
                'owes' => round($t['owes'], 2),
                'rows' => $t['rows'],
                'providers' => count($t['providers']),
            ], $totals)),
        ];
    }

    /**
     * Money in per provider, fund and month, and how many of those are a 0
     * still to be filled in.
     *
     * @param  list<int>  $providerIds
     * @return array<string, array{amount: float, zeros: int}> 'provider|fund|YYYY-MM' => given
     */
    /** The duties the filters pick (fund, fund type, provider). */
    private function duties(array $filters): Collection
    {
        $fundId = filled($filters['fund_id'] ?? null) ? (int) $filters['fund_id'] : null;
        $providerId = filled($filters['fund_provider_id'] ?? null) ? (int) $filters['fund_provider_id'] : null;

        return FundProviderDuty::query()
            ->with(['fund:id,name,currency', 'provider:id,code,name,phone'])
            ->when($fundId, fn ($q, $id) => $q->where('fund_id', $id))
            ->when($filters['fund_type'] ?? null, fn ($q, $type) => $q->whereHas('fund', fn ($f) => $f->where('fund_type', $type)))
            ->when($providerId, fn ($q, $id) => $q->where('fund_provider_id', $id))
            ->get();
    }

    /**
     * Money in to the report's funds that no duty month in it counts, each
     * with why, so that what the duty months were given plus these equals
     * all the money in of those funds (Fund > Funds). With a provider
     * filter, only that provider's money in.
     *
     * @param  array<string, mixed>  $report  build()
     * @return array{rows: list<array<string, mixed>>, totals: list<array{currency: string, counted: float, not_counted: float, all: float}>}
     */
    public function notCounted(array $report, array $filters): array
    {
        $duties = $this->duties($filters);
        $providerId = filled($filters['fund_provider_id'] ?? null) ? (int) $filters['fund_provider_id'] : null;
        $byGiver = $duties->groupBy(fn (FundProviderDuty $d) => $d->fund_provider_id.'|'.$d->fund_id);
        [$from, $to] = [$report['from_month'], $report['to_month']];

        $entries = FundTransaction::query()
            ->with(['fund:id,name,currency', 'provider:id,code,name', 'staff:id,first_name,last_name'])
            ->where('type', FundTransaction::IN)
            ->where('amount', '>', 0)
            ->whereIn('fund_id', $duties->pluck('fund_id')->unique()->all() ?: [0])
            ->when($providerId, fn ($q, $id) => $q->where('fund_provider_id', $id))
            ->orderBy('transacted_on')->orderBy('id')
            ->get();

        $rows = [];
        $totals = [];
        foreach ($entries as $entry) {
            $currency = (string) $entry->fund?->currency;
            $amount = (float) $entry->amount;
            $totals[$currency] ??= ['currency' => $currency, 'counted' => 0.0, 'not_counted' => 0.0, 'all' => 0.0];
            $totals[$currency]['all'] = round($totals[$currency]['all'] + $amount, 2);

            $month = ($entry->for_month ?? $entry->transacted_on)->format('Y-m');
            $mine = $entry->fund_provider_id ? ($byGiver[$entry->fund_provider_id.'|'.$entry->fund_id] ?? collect()) : collect();
            $reason = match (true) {
                $entry->fund_provider_id === null => 'no_provider',
                $mine->isEmpty() => 'no_duty',
                $month > $to => 'after_period',
                $month < $from => 'before_period',
                $mine->contains(fn (FundProviderDuty $d) => $d->covers($month)) => null,
                $mine->every(fn (FundProviderDuty $d) => $month < $d->from_month->format('Y-m')) => 'before_duty',
                default => 'after_duty',
            };
            if ($reason === null) {
                $totals[$currency]['counted'] = round($totals[$currency]['counted'] + $amount, 2);

                continue;
            }
            $totals[$currency]['not_counted'] = round($totals[$currency]['not_counted'] + $amount, 2);
            $rows[] = [
                'date' => $entry->transacted_on->toDateString(),
                'month' => $month,
                'fund_name' => $entry->fund?->name,
                'currency' => $currency,
                'giver' => $entry->provider?->name ?? $entry->staff?->fullName() ?? ($entry->party ?: '—'),
                'remark' => $entry->remark,
                'amount' => $amount,
                'reason' => $reason,
            ];
        }
        uksort($totals, fn ($a, $b) => ($a === 'USD' ? 0 : 1) <=> ($b === 'USD' ? 0 : 1) ?: strcmp($a, $b));

        return ['rows' => $rows, 'totals' => array_values($totals)];
    }

    private function given(array $providerIds, Carbon $from, Carbon $to): array
    {
        if ($providerIds === []) {
            return [];
        }
        $month = 'COALESCE(fund_transactions.for_month, fund_transactions.transacted_on)';

        return FundTransaction::query()
            ->where('type', FundTransaction::IN)
            ->whereIn('fund_provider_id', $providerIds)
            ->whereRaw("{$month} >= ?", [$from->toDateString()])
            ->whereRaw("{$month} <= ?", [$to->copy()->endOfMonth()->toDateString()])
            ->groupBy('fund_provider_id', 'fund_id', DB::raw("to_char({$month}, 'YYYY-MM')"))
            ->get(['fund_provider_id', 'fund_id', DB::raw("to_char({$month}, 'YYYY-MM') as month"), DB::raw('SUM(amount) as amount'), DB::raw('SUM(CASE WHEN amount = 0 THEN 1 ELSE 0 END) as zeros'), DB::raw('MAX(CASE WHEN amount > 0 THEN fund_transactions.transacted_on END) as paid_on')])
            ->mapWithKeys(fn ($r) => [$r->fund_provider_id.'|'.$r->fund_id.'|'.$r->month => [
                'amount' => (float) $r->amount,
                'zeros' => (int) $r->zeros,
                // The day the last money in (with an amount) for this month was given.
                'paid_on' => $r->paid_on ? Carbon::parse($r->paid_on)->toDateString() : null,
            ]])
            ->all();
    }

    /** One sheet: the unpaid months, then a total per currency. */
    public function excel(array $report): string
    {
        $tenant = $this->context->getOrFail();
        $label = fn (string $m) => Carbon::createFromFormat('Y-m-d', $m.'-01')->format('m-Y');

        $options = new Options;
        foreach ([6, 10, 12, 28, 14, 24, 8, 12, 12, 12, 14] as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }

        $path = tempnam(sys_get_temp_dir(), 'fundunpaid');
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Unpaid duty');
        $bold = (new Style)->setFontBold();
        $head = (new Style)->setFontBold()->setBackgroundColor('F3F4F6');

        $writer->addRow(Row::fromValues([$tenant->name], (new Style)->setFontBold()->setFontSize(14)));
        $writer->addRow(Row::fromValues([__('fund_report.unpaid_duty_title').' ('.$label($report['from_month']).' – '.$label($report['to_month']).')'], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues([
            __('fund_report.no'), __('fund_report.month'), __('fund_report.code'), __('fund_report.provided_by'), __('fund_report.phone'),
            __('fund_report.fund'), __('fund_report.currency'), __('fund_report.due'), __('fund_report.given'), __('fund_report.owes'), __('fund_report.status'),
        ], $head));

        foreach ($report['rows'] as $i => $row) {
            $writer->addRow(Row::fromValues([
                $i + 1, $label($row['month']), $row['code'] ?? '', $row['name'], $row['phone'] ?? '',
                $row['fund_name'], $row['currency'], $row['due'], $row['given'] ?: null, $row['owes'],
                __('fund_report.status_'.$row['status']),
            ]));
        }

        $writer->addRow(Row::fromValues([]));
        foreach ($report['totals'] as $total) {
            $writer->addRow(Row::fromValues([
                '', '', '', __('fund_report.total'), '', '', $total['currency'], '', '', $total['owes'], '',
            ], $head));
        }

        $writer->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /**
     * PDF: who has not paid yet, one block per duty provider by name, their
     * unpaid months in order (each duty counted from its own start month),
     * a total per provider and per currency.
     *
     * @param  array<string, mixed>  $report  build()
     * @param  array<string, mixed>  $filters  the filters build() was given; fund_type_name is the type's label, for the heading only
     * @param  string  $show  self::SHOW_UNPAID (who still owes), self::SHOW_PAID (who has paid in full, totals of what was given)
     *                        or self::SHOW_ALL (both, each month with its status); paid and all need build() with include_paid
     */
    public function pdf(array $report, array $filters, string $show = self::SHOW_UNPAID): string
    {
        return $this->renderer->render($this->html($report, $filters, $show), 'A4', 10);
    }

    /**
     * The PDF's page (pdf()), as HTML.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $filters
     */
    public function html(array $report, array $filters, string $show = self::SHOW_UNPAID): string
    {
        $tenant = $this->context->getOrFail();
        $timezone = $tenant->timezone ?: 'Asia/Phnom_Penh';
        $label = fn (string $m) => Carbon::createFromFormat('Y-m-d', $m.'-01')->format('m-Y');

        $rows = array_values(array_filter($report['rows'], fn (array $row) => match ($show) {
            self::SHOW_ALL => true,
            self::SHOW_PAID => $row['status'] === self::PAID,
            default => $row['status'] !== self::PAID,
        }));
        // Which sums the PDF shows: what was given, what is still owed, or both.
        $sums = match ($show) {
            self::SHOW_ALL => ['given', 'owes'],
            self::SHOW_PAID => ['given'],
            default => ['owes'],
        };
        usort($rows, fn ($a, $b) => [mb_strtolower($a['name']), $a['provider_id'], $a['month'], $a['fund_name']] <=> [mb_strtolower($b['name']), $b['provider_id'], $b['month'], $b['fund_name']]);

        $providers = [];
        foreach ($rows as $row) {
            $p = &$providers[$row['provider_id']];
            $p ??= ['name' => $row['name'], 'code' => $row['code'], 'phone' => $row['phone'], 'rows' => [], 'totals' => []];
            $p['rows'][] = $row;
            $p['totals'][$row['currency']] ??= ['given' => 0.0, 'owes' => 0.0];
            foreach (['given', 'owes'] as $k) {
                $p['totals'][$row['currency']][$k] = round($p['totals'][$row['currency']][$k] + $row[$k], 2);
            }
            unset($p);
        }

        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['currency']] ??= ['currency' => $row['currency'], 'given' => 0.0, 'owes' => 0.0];
            foreach (['given', 'owes'] as $k) {
                $totals[$row['currency']][$k] = round($totals[$row['currency']][$k] + $row[$k], 2);
            }
        }
        uksort($totals, fn ($a, $b) => ($a === 'USD' ? 0 : 1) <=> ($b === 'USD' ? 0 : 1) ?: strcmp($a, $b));

        $fundId = $filters['fund_id'] ?? null;
        $providerId = $filters['fund_provider_id'] ?? null;
        $scope = array_values(array_filter([
            filled($filters['fund_type_name'] ?? null) ? __('fund_report.fund_type').': '.$filters['fund_type_name'] : null,
            filled($fundId) ? __('fund_report.fund').': '.(Fund::query()->find($fundId)?->name ?? '—') : null,
            filled($providerId) ? __('fund_report.provided_by').': '.(FundProvider::query()->find($providerId)?->name ?? '—') : null,
        ]));

        return view('pdf.fund-unpaid-duty', [
            'tenant' => $tenant,
            'logoDataUri' => PdfImageEncoder::dataUri($tenant->logoPath()),
            'khmerFontRegular' => KhmerFont::dataUri('Regular'),
            'khmerFontBold' => KhmerFont::dataUri('Bold'),
            'period' => $label($report['from_month']).' – '.$label($report['to_month']),
            'scope' => $scope,
            'providers' => array_values($providers),
            'totals' => array_values($totals),
            'show' => $show,
            // Paid & unpaid: the money in no duty month counts, so the totals add up to the fund's money in.
            'notCounted' => $show === self::SHOW_ALL ? $this->notCounted($report, $filters) : null,
            'sums' => $sums,
            'date' => fn (?string $iso) => $iso ? Carbon::parse($iso)->format('d-m-Y') : '',
            'label' => $label,
            'money' => fn (float $v, string $currency) => $currency === 'KHR' ? number_format($v, 0).' ៛' : '$'.number_format($v, 2),
            'generatedAt' => now($timezone)->format('d-m-Y H:i'),
        ])->render();
    }
}
