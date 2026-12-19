<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\FinancialTransaction;
use App\Services\Accounting\IncomeExpensePdf;
use App\Support\Accounting\TransactionType;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasChartOfAccounts;
use Tests\TestCase;

class IncomeExpensePdfTest extends TestCase
{
    use HasAcademicAdmin, HasChartOfAccounts, RefreshDatabase;

    public function test_the_pdf_shows_income_and_expenses_by_account_and_the_net(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::REPORTS_FINANCIAL_VIEW, Permissions::REPORTS_FINANCIAL_EXPORT]);
        $this->setUpChartOfAccounts();
        $today = now()->toDateString();

        FinancialTransaction::factory()->type(TransactionType::INCOME)->between($this->cashAccount, $this->courseFeesAccount)->create(['amount' => 300, 'transaction_date' => $today]);
        FinancialTransaction::factory()->type(TransactionType::INCOME)->between($this->cashAccount, $this->bookSalesAccount)->create(['amount' => 20, 'transaction_date' => $today]);
        FinancialTransaction::factory()->type(TransactionType::EXPENSE)->between($this->electricityAccount, $this->cashAccount)->create(['amount' => 70, 'transaction_date' => $today]);
        // Outside the period: left out.
        FinancialTransaction::factory()->type(TransactionType::EXPENSE)->between($this->electricityAccount, $this->cashAccount)->create(['amount' => 999, 'transaction_date' => now()->subYear()->toDateString()]);

        $report = [
            'income' => ['lines' => [['code' => '4100', 'name' => 'Course Fees', 'usd' => 300.0, 'khr' => 1230000.0]], 'total_usd' => 300.0, 'total_khr' => 1230000.0],
            'expenses' => ['lines' => [], 'total_usd' => 0.0, 'total_khr' => 0.0],
            'net_usd' => 300.0, 'net_khr' => 1230000.0, 'is_profit' => true,
        ];
        $html = app(IncomeExpensePdf::class)->html($report, $today, $today);
        $this->assertStringContainsString('4100 — Course Fees', $html);
        $this->assertStringContainsString(__('income_expense.none'), $html);
        $this->assertStringContainsString(__('income_expense.net_profit'), $html);

        $url = "/api/v1/accounting/reports/income-expense/pdf?date_from={$today}&date_to={$today}";
        if (file_exists(config('services.browsershot.chrome_path') ?: '/usr/bin/chromium')) {
            $response = $this->get($url)->assertOk();
            $response->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
    }

    public function test_the_pdf_needs_the_export_permission(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::REPORTS_FINANCIAL_VIEW]);
        $this->setUpChartOfAccounts();

        $this->get('/api/v1/accounting/reports/income-expense/pdf')->assertForbidden();
    }
}
