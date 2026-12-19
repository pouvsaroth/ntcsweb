<?php

declare(strict_types=1);

namespace App\Services\Loan;

use App\Models\SavingsAccount;
use App\Services\Pdf\BrowsershotRenderer;
use App\Services\Pdf\KhmerFont;
use App\Services\Pdf\PdfImageEncoder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Loan > Savings > Export PDF: the savings statement as the page shows it —
 * totals, then every deposit and withdrawal with its remark and the balance
 * after it, each in USD and KHR at the rate on its own date. Rendered from
 * the same SavingsAccountResource array the page reads, so the figures match.
 */
final class SavingsStatementPdf
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly BrowsershotRenderer $renderer,
    ) {}

    /** @param  array<string, mixed>  $account  SavingsAccountResource, resolved, with `statement`. */
    public function html(array $account): string
    {
        $tenant = $this->context->getOrFail();
        $timezone = $tenant->timezone ?: 'Asia/Phnom_Penh';

        return view('pdf.savings-statement', [
            'tenant' => $tenant,
            'logoDataUri' => PdfImageEncoder::dataUri($tenant->logoPath()),
            'khmerFontRegular' => KhmerFont::dataUri('Regular'),
            'khmerFontBold' => KhmerFont::dataUri('Bold'),
            'account' => $account,
            'entries' => $account['statement'] ?? [],
            'asOf' => now($timezone)->format('d-m-Y'),
            'generatedAt' => now($timezone)->format('d-m-Y H:i'),
            'date' => fn (?string $iso) => $iso ? Carbon::parse($iso)->format('d-m-Y') : '—',
            'usd' => fn ($v) => $v === null ? '—' : '$'.number_format((float) $v, 2),
            'khr' => fn ($v) => $v === null ? '—' : number_format((float) $v, 0).' ៛',
        ])->render();
    }

    /** @param  array<string, mixed>  $account */
    public function pdf(array $account): string
    {
        return $this->renderer->render($this->html($account), 'A4', 10);
    }

    public static function fileName(SavingsAccount $account): string
    {
        return 'savings-statement-'.($account->account_no ?: 'account').'.pdf';
    }
}
