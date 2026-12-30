<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Account;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\FinancialTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\AccountingReportService;
use App\Services\Billing\CurrencyConversionService;
use App\Support\Accounting\AccountType;
use App\Support\Accounting\TransactionType;
use App\Support\Authorization\Permissions;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Every figure is a single aggregate query — see AccountingReportService's
 * own docblock for why this stays cheap regardless of ledger size. Mirrors
 * BillingDashboardController's shape exactly, one level up (Accounting sits
 * on top of Billing, not beside it).
 */
final class AccountingDashboardController extends Controller
{
    public function __construct(
        private readonly AccountingReportService $reports,
        private readonly TenantContext $tenantContext,
        private readonly CurrencyConversionService $currency,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission(Permissions::ACCOUNTING_DASHBOARD_VIEW), 403);

        $request->validate(['today' => ['nullable', 'date_format:Y-m-d']]);

        // "Today" is the viewer's calendar day, sent by the dashboard. The
        // server runs on UTC, so its own today() is still yesterday until
        // 07:00 in Cambodia — only a fallback for callers that don't send it.
        $today = $request->string('today')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: null;
        $dateTo = $request->string('date_to')->toString() ?: null;

        // The main Dashboard asks for the school's own money only (see AccountingReportService::schoolScope()).
        $school = $request->boolean('school_only');
        $currency = $this->tenantContext->getOrFail()->default_currency;

        // Every figure in USD and in KHR (each amount at the rate on its own
        // date); the plain fields stay in the school's currency, as before.
        $both = CurrencyConversionService::both(fn () => $this->figures($dateFrom, $dateTo, $today, $school));
        $main = $both[$currency];

        $data = ['currency' => $currency, ...$main];
        foreach ($main as $key => $value) {
            if (is_numeric($value)) {
                $data["{$key}_usd"] = $both['USD'][$key];
                $data["{$key}_khr"] = $both['KHR'][$key];
            }
        }
        $data['cash_accounts'] = array_map(fn (array $account, int $i) => [
            ...$account,
            'balance_usd' => $both['USD']['cash_accounts'][$i]['balance'],
            'balance_khr' => $both['KHR']['cash_accounts'][$i]['balance'],
        ], $main['cash_accounts'], array_keys($main['cash_accounts']));

        return ApiResponse::success($data);
    }

    /**
     * The summary figures, converted into CurrencyConversionService::target().
     *
     * @return array<string, mixed>
     */
    private function figures(?string $dateFrom, ?string $dateTo, string $today, bool $school): array
    {
        $revenue = $this->reports->totalRevenue($dateFrom, $dateTo, $school);
        $expenses = $this->reports->totalExpenses($dateFrom, $dateTo, $school);

        return [
            'total_revenue' => $revenue,
            'total_expenses' => $expenses,
            'net_profit' => round($revenue - $expenses, 2),
            'todays_income' => $this->reports->totalRevenue($today, $today, $school),
            'todays_expenses' => $this->reports->totalExpenses($today, $today, $school),
            'outstanding_receivables' => $this->receivables(Invoice::query()->outstanding()),
            'overdue_receivables' => $this->receivables(Invoice::query()->overdue()),
            ...$this->cashByAccount(),
        ];
    }

    /**
     * The rows behind the dashboard's income tiles — every posting that
     * touches a Revenue account in the range, oldest first. Signed the same
     * way totalRevenue() nets them (credit to revenue +, debit to revenue −,
     * i.e. a cancelled/refunded payment's reversal is negative), so the rows
     * add up to `total`, which is exactly the tile's figure. Each row keeps
     * its own currency; `total` is converted to the school's, like the tile.
     * A cancelled payment and its reversal are both left out when both are in
     * the range (they net to nothing). A refund stays: that money moved. So
     * does a cancellation of a payment from before the range, which does
     * lower this range's total.
     * Unpaginated: bounded by one date range (the tile only ever asks for a
     * month), not by ledger size.
     */
    public function income(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission(Permissions::ACCOUNTING_DASHBOARD_VIEW), 403);

        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        $revenueIds = Account::query()->where('type', AccountType::REVENUE)->pluck('id')->all();

        $transactions = FinancialTransaction::query()
            ->whereDate('transaction_date', '>=', $validated['date_from'])
            ->whereDate('transaction_date', '<=', $validated['date_to'])
            ->where(fn ($query) => $query->whereIn('credit_account_id', $revenueIds)->orWhereIn('debit_account_id', $revenueIds))
            ->when($request->boolean('school_only'), fn ($query) => AccountingReportService::schoolScope($query))
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get(['id', 'type', 'transaction_date', 'description', 'amount', 'currency', 'debit_account_id', 'credit_account_id', 'reference_type', 'reference_id', 'reverses_transaction_id']);

        $cancelled = $transactions
            ->where('type', TransactionType::ADJUSTMENT)
            ->whereNotNull('reverses_transaction_id')
            ->whereIn('reverses_transaction_id', $transactions->pluck('id'));
        $transactions = $transactions->whereNotIn('id', [...$cancelled->pluck('id'), ...$cancelled->pluck('reverses_transaction_id')]);

        // A payment's income posting and any reversal of it both reference
        // the Payment — one batched load for all of them.
        $payments = Payment::query()
            ->whereIn('id', $transactions->where('reference_type', Payment::class)->pluck('reference_id')->unique())
            ->with([
                'student',
                'invoice.company',
                'invoice.schoolClass',
                'invoice.items.product',
                'invoice.items.reference' => fn (MorphTo $morph) => $morph->morphWith([Enrollment::class => ['coursePackage']]),
            ])
            ->get()
            ->keyBy('id');

        $rows = $transactions
            ->map(function (FinancialTransaction $transaction) use ($revenueIds, $payments) {
                $sign = (in_array($transaction->credit_account_id, $revenueIds) ? 1 : 0)
                    - (in_array($transaction->debit_account_id, $revenueIds) ? 1 : 0);

                return $sign === 0 ? null : [
                    'id' => $transaction->id,
                    'date' => $transaction->transaction_date?->toDateString(),
                    'description' => $this->incomeDescription($transaction, $payments),
                    'amount' => $sign * (float) $transaction->amount,
                    'currency' => $transaction->currency,
                ];
            })
            ->filter()
            ->values();

        $total = CurrencyConversionService::both(fn () => $this->reports->totalRevenue($validated['date_from'], $validated['date_to'], $request->boolean('school_only')));
        $currency = $this->tenantContext->getOrFail()->default_currency;

        return ApiResponse::success([
            'currency' => $currency,
            'total' => $total[$currency],
            'total_usd' => $total['USD'],
            'total_khr' => $total['KHR'],
            'items' => $rows,
        ]);
    }

    /**
     * The rows behind the dashboard's expense tiles — every posting that
     * touches an Expense account in the range, oldest first. Signed the way
     * totalExpenses() nets them (debit to expense +, credit to expense −), so
     * the rows add up to `total`, the tile's figure. Same shape as income().
     */
    public function expenses(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission(Permissions::ACCOUNTING_DASHBOARD_VIEW), 403);

        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        $expenseIds = Account::query()->where('type', AccountType::EXPENSE)->pluck('id')->all();

        $transactions = FinancialTransaction::query()
            ->whereDate('transaction_date', '>=', $validated['date_from'])
            ->whereDate('transaction_date', '<=', $validated['date_to'])
            ->where(fn ($query) => $query->whereIn('debit_account_id', $expenseIds)->orWhereIn('credit_account_id', $expenseIds))
            ->when($request->boolean('school_only'), fn ($query) => AccountingReportService::schoolScope($query))
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get(['id', 'transaction_date', 'description', 'amount', 'currency', 'debit_account_id', 'credit_account_id', 'reference_type', 'reference_id']);

        $expenseMorph = (new Expense)->getMorphClass();
        $expenses = Expense::query()
            ->whereIn('id', $transactions->where('reference_type', $expenseMorph)->pluck('reference_id')->unique())
            ->with(['account', 'supplier', 'expenseEntity'])
            ->get()
            ->keyBy('id');

        $rows = $transactions
            ->map(function (FinancialTransaction $transaction) use ($expenseIds, $expenses, $expenseMorph) {
                $sign = (in_array($transaction->debit_account_id, $expenseIds) ? 1 : 0)
                    - (in_array($transaction->credit_account_id, $expenseIds) ? 1 : 0);
                $expense = $transaction->reference_type === $expenseMorph ? $expenses->get($transaction->reference_id) : null;

                return $sign === 0 ? null : [
                    'id' => $transaction->id,
                    'date' => $transaction->transaction_date?->toDateString(),
                    'description' => $this->expenseDescription($transaction, $expense),
                    'amount' => $sign * (float) $transaction->amount,
                    'currency' => $transaction->currency,
                ];
            })
            ->filter()
            ->values();

        $total = CurrencyConversionService::both(fn () => $this->reports->totalExpenses($validated['date_from'], $validated['date_to'], $request->boolean('school_only')));
        $currency = $this->tenantContext->getOrFail()->default_currency;

        return ApiResponse::success([
            'currency' => $currency,
            'total' => $total[$currency],
            'total_usd' => $total['USD'],
            'total_khr' => $total['KHR'],
            'items' => $rows,
        ]);
    }

    /**
     * "Category — Vendor — Description (Expense for)" for a paid expense; the
     * ledger's own description for anything else (adjustments, reversals).
     */
    private function expenseDescription(FinancialTransaction $transaction, ?Expense $expense): ?string
    {
        if ($expense === null) {
            return $transaction->description;
        }

        $vendor = $expense->supplier?->name ?? $expense->vendor;
        // Skip the vendor when the description already names it (e.g. "Loan interest — Lender").
        if ($vendor !== null && $expense->description !== null && str_contains($expense->description, $vendor)) {
            $vendor = null;
        }
        $parts = array_filter([$expense->account?->name, $vendor, $expense->description]);
        $text = $parts === [] ? (string) $transaction->description : implode(' — ', $parts);

        return $expense->expenseEntity ? "{$text} ({$expense->expenseEntity->name})" : $text;
    }

    /**
     * "Student name — Course" for a payment (the course package for an
     * enrollment invoice, else the invoice's product names — see
     * Invoice::courseName()); the ledger's own description for anything
     * not paid by a student (manual income, adjustments). A company class
     * invoice reads "Company — Course — Class (invoice number)": a company
     * often pays the same amount for several classes on one day, and those
     * rows would otherwise look like one payment listed twice.
     *
     * @param  Collection<int, Payment>  $payments
     */
    private function incomeDescription(FinancialTransaction $transaction, Collection $payments): ?string
    {
        $payment = $transaction->reference_type === Payment::class ? $payments->get($transaction->reference_id) : null;

        if ($payment === null) {
            return $transaction->description;
        }

        $invoice = $payment->invoice;

        // A company class invoice's payment has no student — name the company.
        if ($payment->student === null && $invoice?->company !== null) {
            return implode(' — ', array_filter([$invoice->company->name, $invoice->courseName(), $invoice->schoolClass?->name]))." ({$invoice->invoice_number})";
        }

        $parts = array_filter([$payment->student?->fullName(), $invoice?->courseName()]);

        return $parts === [] ? $transaction->description : implode(' — ', $parts);
    }

    /**
     * Unpaid invoice balances in the school's currency: USD and KHR invoices
     * are each converted at the rate on their invoice date, never added raw.
     *
     * @param  Builder<Invoice>  $query
     */
    private function receivables(Builder $query): float
    {
        $rows = $query
            ->select('currency', DB::raw('DATE(invoice_date) as tx_date'), DB::raw('SUM(balance) as total'))
            ->groupBy('currency', DB::raw('DATE(invoice_date)'))
            ->get();

        return $this->currency->sumConverted($rows, $this->tenantContext->getOrFail());
    }

    /**
     * Per-account cash/bank balances, plus the combined total — computed
     * separately from the placeholder above to keep one query per account
     * (a school realistically has a handful of these, never thousands).
     */
    private function cashByAccount(): array
    {
        $accounts = Account::query()->bankOrCash()->active()->get();

        $balances = $accounts->map(fn (Account $account) => [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'balance' => $this->reports->netDebit([$account->id]),
        ])->all();

        return [
            'cash_accounts' => $balances,
            'total_cash_balance' => round(array_sum(array_column($balances, 'balance')), 2),
        ];
    }
}
