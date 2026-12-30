<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\CurrencyRate;
use App\Models\CustomerLoanPayment;
use App\Models\Expense;
use App\Models\ExpenseEntity;
use App\Models\FinancialTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Student;
use App\Models\Supplier;
use App\Services\Accounting\FinancialTransactionService;
use App\Support\Authorization\Permissions;
use App\Support\Billing\PaymentMethod;
use App\Support\Billing\ProductType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasChartOfAccounts;
use Tests\TestCase;

class AccountingDashboardTest extends TestCase
{
    use HasAcademicAdmin, HasChartOfAccounts, RefreshDatabase;

    public function test_the_dashboard_reflects_revenue_expenses_and_cash_balance(): void
    {
        $this->actingAsAdminWithPermissions([
            Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE, Permissions::ACCOUNTING_DASHBOARD_VIEW,
        ]);
        $this->setUpChartOfAccounts();

        $course = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 100]);
        $student = Student::factory()->create();
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'student_id' => $student->id,
            'items' => [['product_id' => $course->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 100, 'payment_method' => PaymentMethod::CASH])->assertCreated();

        $response = $this->getJson('/api/v1/accounting/dashboard')->assertOk();
        $response->assertJsonPath('data.total_revenue', 100);
        $response->assertJsonPath('data.total_expenses', 0);
        $response->assertJsonPath('data.net_profit', 100);
        $response->assertJsonPath('data.todays_income', 100);
        $response->assertJsonPath('data.total_cash_balance', 100);
    }

    /**
     * Regression: ledger rows used to always be stamped USD, so a KHR school's
     * 80,000 ៛ payment was converted again (80,000 × 4,100) on the dashboard.
     */
    public function test_todays_figures_follow_the_viewers_day_not_the_servers_utc_day(): void
    {
        $this->actingAsAdminWithPermissions([
            Permissions::INVOICES_CREATE,
            Permissions::PAYMENTS_CREATE,
            Permissions::ACCOUNTING_DASHBOARD_VIEW,
        ]);
        $this->setUpChartOfAccounts();

        $course = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 100]);
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'student_id' => Student::factory()->create()->id,
            'items' => [['product_id' => $course->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 100, 'payment_method' => PaymentMethod::CASH])->assertCreated();

        $paidOn = FinancialTransaction::query()->firstOrFail()->transaction_date->toDateString();
        $dayAfter = CarbonImmutable::parse($paidOn)->addDay()->toDateString();

        $this->getJson("/api/v1/accounting/dashboard?today={$paidOn}")->assertOk()->assertJsonPath('data.todays_income', 100);
        $quietDay = $this->getJson("/api/v1/accounting/dashboard?today={$dayAfter}")->assertOk()->assertJsonPath('data.todays_income', 0);
        // Revenue is -1 * the net debit; with nothing posted that must be 0, not -0 (shown as "-0" on the dashboard).
        $this->assertStringNotContainsString('"todays_income":-0', $quietDay->getContent());
        $this->getJson('/api/v1/accounting/dashboard?today=not-a-date')->assertUnprocessable();
    }

    public function test_a_khr_payment_is_booked_in_khr_and_not_converted_again(): void
    {
        $this->actingAsAdminWithPermissions([
            Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE, Permissions::ACCOUNTING_DASHBOARD_VIEW,
        ]);
        $this->setUpChartOfAccounts();
        $this->tenant->update(['default_currency' => 'KHR']);
        $this->admin->load('tenant');
        CurrencyRate::factory()->create(['effective_date' => now(), 'khr_per_usd' => 4100]);

        $course = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 80000, 'currency' => 'KHR']);
        $student = Student::factory()->create();
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'student_id' => $student->id,
            'items' => [['product_id' => $course->id, 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('data.currency', 'KHR')->json('data.id');

        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 80000, 'payment_method' => PaymentMethod::CASH])->assertCreated();

        $this->assertSame('KHR', FinancialTransaction::query()->firstOrFail()->currency);
        $this->assertSame('KHR', Payment::query()->firstOrFail()->currency);

        $response = $this->getJson('/api/v1/accounting/dashboard')->assertOk();
        $response->assertJsonPath('data.currency', 'KHR');
        $this->assertEqualsWithDelta(80000.0, $response->json('data.total_revenue'), 0.001);
        $this->assertEqualsWithDelta(80000.0, $response->json('data.todays_income'), 0.001);
    }

    public function test_every_figure_is_also_given_in_dollars_and_riel(): void
    {
        $this->actingAsAdminWithPermissions([
            Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE, Permissions::ACCOUNTING_DASHBOARD_VIEW,
        ]);
        $this->setUpChartOfAccounts();
        CurrencyRate::factory()->create(['effective_date' => '2020-01-01', 'khr_per_usd' => 4000]);

        // A $100 invoice paid in full and an 80,000 ៛ invoice left unpaid.
        $usd = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 100, 'currency' => 'USD']);
        $khr = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 80000, 'currency' => 'KHR']);
        $paidId = $this->postJson('/api/v1/invoices', [
            'student_id' => Student::factory()->create()->id,
            'currency' => 'USD',
            'items' => [['product_id' => $usd->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$paidId}/payments", ['amount' => 100, 'payment_method' => PaymentMethod::CASH])->assertCreated();
        $this->postJson('/api/v1/invoices', [
            'student_id' => Student::factory()->create()->id,
            'currency' => 'KHR',
            'items' => [['product_id' => $khr->id, 'quantity' => 1]],
        ])->assertCreated();

        $data = $this->getJson('/api/v1/accounting/dashboard')->assertOk()->json('data');

        $this->assertEquals([100, 400000], [$data['total_revenue_usd'], $data['total_revenue_khr']]);
        $this->assertEquals([100, 400000], [$data['net_profit_usd'], $data['net_profit_khr']]);
        $this->assertEquals([100, 400000], [$data['todays_income_usd'], $data['todays_income_khr']]);
        $this->assertEquals([20, 80000], [$data['outstanding_receivables_usd'], $data['outstanding_receivables_khr']]);
        $this->assertEquals([100, 400000], [$data['total_cash_balance_usd'], $data['total_cash_balance_khr']]);
        $cash = collect($data['cash_accounts'])->firstWhere('balance', 100);
        $this->assertEquals([100, 400000], [$cash['balance_usd'], $cash['balance_khr']]);

        $today = now()->toDateString();
        $income = $this->getJson("/api/v1/accounting/dashboard/income?date_from={$today}&date_to={$today}")->assertOk()->json('data');
        $this->assertEquals([100, 100, 400000], [$income['total'], $income['total_usd'], $income['total_khr']]);
        $expenses = $this->getJson("/api/v1/accounting/dashboard/expenses?date_from={$today}&date_to={$today}")->assertOk()->json('data');
        $this->assertEquals([0, 0], [$expenses['total_usd'], $expenses['total_khr']]);
    }

    public function test_the_income_detail_lists_each_posting_oldest_first_and_adds_up_to_the_tile(): void
    {
        $this->actingAsAdminWithPermissions([
            Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE, Permissions::PAYMENTS_CANCEL, Permissions::ACCOUNTING_DASHBOARD_VIEW,
        ]);
        $this->setUpChartOfAccounts();

        $course = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 100]);
        $student = Student::factory()->create();
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'student_id' => $student->id,
            'items' => [['product_id' => $course->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 30, 'payment_method' => PaymentMethod::CASH, 'payment_date' => $today])->assertCreated();
        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 50, 'payment_method' => PaymentMethod::CASH, 'payment_date' => $yesterday])->assertCreated();
        $cancelledId = $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 20, 'payment_method' => PaymentMethod::CASH, 'payment_date' => $today])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/payments/{$cancelledId}/cancel", ['reason' => 'Entered twice'])->assertOk();

        $response = $this->getJson("/api/v1/accounting/dashboard/income?date_from={$yesterday}&date_to={$today}")->assertOk();

        // The cancelled 20 and its reversal are left out: together they are nothing.
        $this->assertSame([$yesterday, $today], array_column($response->json('data.items'), 'date'));
        $this->assertEquals([50, 30], array_column($response->json('data.items'), 'amount'));
        $this->assertEqualsWithDelta(80.0, $response->json('data.total'), 0.001);
        // Not an enrollment invoice, so the product name stands in for the course.
        $this->assertSame("{$student->fullName()} — {$course->name}", $response->json('data.items.0.description'));
    }

    public function test_the_income_detail_keeps_refunds_and_cancellations_of_earlier_payments(): void
    {
        $this->actingAsAdminWithPermissions([
            Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE, Permissions::PAYMENTS_CANCEL, Permissions::ACCOUNTING_DASHBOARD_VIEW,
        ]);
        $this->setUpChartOfAccounts();
        $course = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 100]);
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'student_id' => Student::factory()->create()->id,
            'items' => [['product_id' => $course->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $today = now()->toDateString();
        $pay = fn (int $amount, string $date) => $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => $amount, 'payment_method' => PaymentMethod::CASH, 'payment_date' => $date])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/payments/'.$pay(20, now()->subDay()->toDateString()).'/cancel', ['reason' => 'Entered twice'])->assertOk();
        $this->postJson('/api/v1/payments/'.$pay(30, $today).'/refund', ['reason' => 'Student left'])->assertOk();

        $response = $this->getJson("/api/v1/accounting/dashboard/income?date_from={$today}&date_to={$today}")->assertOk();

        $this->assertEqualsCanonicalizing([-20, 30, -30], array_column($response->json('data.items'), 'amount'));
        $this->assertEqualsWithDelta(-20.0, $response->json('data.total'), 0.001);
    }

    public function test_the_expense_detail_lists_each_paid_expense_and_adds_up_to_the_tile(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ACCOUNTING_DASHBOARD_VIEW]);
        $this->setUpChartOfAccounts();

        $supplier = Supplier::factory()->create(['name' => 'EDC']);
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $ledger = app(FinancialTransactionService::class);
        foreach ([[$yesterday, 40, 'March bill'], [$today, 25, 'April bill']] as [$date, $amount, $description]) {
            $expense = Expense::factory()->create([
                'account_id' => $this->electricityAccount->id, 'expense_entity_id' => $this->expenseEntity->id,
                'supplier_id' => $supplier->id, 'amount' => $amount, 'currency' => 'USD', 'description' => $description,
            ]);
            $ledger->postExpensePayment($this->electricityAccount, $this->cashAccount, $amount, $date, $expense, $this->admin);
        }

        $response = $this->getJson("/api/v1/accounting/dashboard/expenses?date_from={$yesterday}&date_to={$today}")->assertOk();

        $this->assertSame([$yesterday, $today], array_column($response->json('data.items'), 'date'));
        $this->assertEquals([40, 25], array_column($response->json('data.items'), 'amount'));
        $this->assertEqualsWithDelta(65.0, $response->json('data.total'), 0.001);
        $this->assertSame('Electricity — EDC — March bill (Newtech)', $response->json('data.items.0.description'));

        $todayOnly = $this->getJson("/api/v1/accounting/dashboard/expenses?date_from={$today}&date_to={$today}")->assertOk();
        $this->assertEqualsWithDelta(25.0, $todayOnly->json('data.total'), 0.001);
    }

    public function test_school_only_leaves_out_loan_interest_and_expenses_for_others(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE, Permissions::ACCOUNTING_DASHBOARD_VIEW]);
        $this->setUpChartOfAccounts();
        $this->expenseEntity->update(['is_school' => true]);
        $family = ExpenseEntity::factory()->create(['name' => 'Family']);
        $ledger = app(FinancialTransactionService::class);

        // Income: a student payment (school) and Owe interest (not school).
        $course = Product::factory()->create(['type' => ProductType::COURSE_FEE, 'price' => 100]);
        $invoiceId = $this->postJson('/api/v1/invoices', ['student_id' => Student::factory()->create()->id, 'items' => [['product_id' => $course->id, 'quantity' => 1]]])
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$invoiceId}/payments", ['amount' => 100, 'payment_method' => PaymentMethod::CASH])->assertCreated();
        // The school's day the payment was booked on (see the UTC test above).
        $today = FinancialTransaction::query()->firstOrFail()->transaction_date->toDateString();
        $ledger->postLending('INCOME', $this->cashAccount, $this->otherIncomeAccount, 30, 'USD', $today, 'Loan interest', (new CustomerLoanPayment)->getMorphClass(), 999, $this->admin);

        // Expenses: for the school 40, for the family 25, none picked 10.
        foreach ([[$this->expenseEntity->id, 40], [$family->id, 25], [null, 10]] as [$entity, $amount]) {
            $expense = Expense::factory()->create(['account_id' => $this->electricityAccount->id, 'expense_entity_id' => $entity, 'amount' => $amount, 'currency' => 'USD']);
            $ledger->postExpensePayment($this->electricityAccount, $this->cashAccount, $amount, $today, $expense, $this->admin);
        }

        $all = $this->getJson("/api/v1/accounting/dashboard?today={$today}")->assertOk();
        $this->assertEqualsWithDelta(130.0, $all->json('data.total_revenue'), 0.001);
        $this->assertEqualsWithDelta(75.0, $all->json('data.total_expenses'), 0.001);

        $school = $this->getJson("/api/v1/accounting/dashboard?today={$today}&school_only=1")->assertOk();
        $this->assertEqualsWithDelta(100.0, $school->json('data.total_revenue'), 0.001);
        $this->assertEqualsWithDelta(100.0, $school->json('data.todays_income'), 0.001);
        $this->assertEqualsWithDelta(50.0, $school->json('data.total_expenses'), 0.001);
        $this->assertEqualsWithDelta(50.0, $school->json('data.todays_expenses'), 0.001);

        // The detail lists match the tiles.
        $income = $this->getJson("/api/v1/accounting/dashboard/income?date_from={$today}&date_to={$today}&school_only=1")->assertOk();
        $this->assertEquals([100], array_column($income->json('data.items'), 'amount'));
        $this->assertEqualsWithDelta(100.0, $income->json('data.total'), 0.001);
        $expenses = $this->getJson("/api/v1/accounting/dashboard/expenses?date_from={$today}&date_to={$today}&school_only=1")->assertOk();
        $this->assertEqualsCanonicalizing([40, 10], array_column($expenses->json('data.items'), 'amount'));
        $this->assertEqualsWithDelta(50.0, $expenses->json('data.total'), 0.001);
    }

    public function test_the_dashboard_requires_the_accounting_dashboard_view_permission(): void
    {
        $this->actingAsAdminWithPermissions([]);

        $this->getJson('/api/v1/accounting/dashboard')->assertForbidden();
    }
}
