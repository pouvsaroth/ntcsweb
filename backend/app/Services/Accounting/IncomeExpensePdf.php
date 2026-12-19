<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Services\Pdf\BrowsershotRenderer;
use App\Services\Pdf\KhmerFont;
use App\Services\Pdf\PdfImageEncoder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Financial Reports > PDF: income by account, expenses by account and the
 * net profit or loss for a date range, in USD and KHR. Rendered from the
 * same figures the Profit & Loss tab shows, so they match the screen.
 */
final class IncomeExpensePdf
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly BrowsershotRenderer $renderer,
    ) {}

    /**
     * @param  array{income: array{lines: list<array{code: ?string, name: string, usd: float, khr: float}>, total_usd: float, total_khr: float},
     *               expenses: array{lines: list<array{code: ?string, name: string, usd: float, khr: float}>, total_usd: float, total_khr: float},
     *               net_usd: float, net_khr: float, is_profit: bool}  $report
     */
    public function html(array $report, ?string $dateFrom, ?string $dateTo): string
    {
        $tenant = $this->context->getOrFail();
        $timezone = $tenant->timezone ?: 'Asia/Phnom_Penh';
        $date = fn (?string $iso) => $iso ? Carbon::parse($iso)->format('d-m-Y') : null;

        return view('pdf.income-expense', [
            'tenant' => $tenant,
            'logoDataUri' => PdfImageEncoder::dataUri($tenant->logoPath()),
            'khmerFontRegular' => KhmerFont::dataUri('Regular'),
            'khmerFontBold' => KhmerFont::dataUri('Bold'),
            'report' => $report,
            'from' => $date($dateFrom),
            'to' => $date($dateTo),
            'generatedAt' => now($timezone)->format('d-m-Y H:i'),
            'usd' => fn ($v) => '$'.number_format((float) $v, 2),
            'khr' => fn ($v) => number_format((float) $v, 0).' ៛',
        ])->render();
    }

    public function pdf(array $report, ?string $dateFrom, ?string $dateTo): string
    {
        return $this->renderer->render($this->html($report, $dateFrom, $dateTo), 'A4', 10);
    }
}
