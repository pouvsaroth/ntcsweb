<?php

declare(strict_types=1);

namespace Tests\Feature\Fund;

use App\Models\CurrencyRate;
use App\Models\FinancialTransaction;
use App\Models\Fund;
use App\Models\FundProvider;
use App\Models\FundTransaction;
use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Services\Fund\FundEntriesPdf;
use App\Support\Accounting\TransactionType;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasChartOfAccounts;
use Tests\TestCase;

/** Fund > Funds: pots of money with a type, money in / out with remarks, and the ledger kept in step. */
class FundTest extends TestCase
{
    use HasAcademicAdmin, HasChartOfAccounts, RefreshDatabase;

    private const ALL = [
        Permissions::FUNDS_VIEW, Permissions::FUNDS_CREATE, Permissions::FUNDS_UPDATE, Permissions::FUNDS_DELETE,
        Permissions::REPORTS_FINANCIAL_VIEW,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions(self::ALL);
        $this->setUpChartOfAccounts();

        $category = LookupCategory::query()->create(['code' => 'FUND_TYPE', 'name' => 'Fund Type']);
        foreach (['BUILDING', 'SCHOLARSHIP'] as $i => $code) {
            LookupValue::query()->create(['lookup_category_id' => $category->id, 'code' => $code, 'sort_order' => $i]);
        }
    }

    private function create(array $overrides = []): array
    {
        return $this->postJson('/api/v1/funds', [
            'name' => 'Building fund',
            'fund_type' => 'BUILDING',
            'currency' => 'USD',
            'opened_on' => now()->subDays(10)->toDateString(),
            'opening_amount' => 1000,
            'cash_account_id' => $this->cashAccount->id,
            'party' => 'Board',
            ...$overrides,
        ])->assertCreated()->json('data');
    }

    private function entry(int $fundId, string $type, float $amount, ?string $date = null, ?string $party = null, ?string $remark = null)
    {
        return $this->postJson("/api/v1/funds/{$fundId}/entries", [
            'type' => $type, 'amount' => $amount, 'transacted_on' => $date ?? now()->toDateString(),
            'cash_account_id' => $this->cashAccount->id, 'party' => $party, 'remark' => $remark,
        ]);
    }

    private function cash(): float
    {
        $id = $this->cashAccount->id;

        return (float) FinancialTransaction::query()->where('debit_account_id', $id)->sum('amount') - (float) FinancialTransaction::query()->where('credit_account_id', $id)->sum('amount');
    }

    public function test_a_fund_with_opening_money_posts_cash_and_the_funds_account(): void
    {
        $fund = $this->create();

        $this->assertMatchesRegularExpression('/^F\d{5}$/', $fund['fund_no']);
        $this->assertSame('BUILDING', $fund['fund_type']);
        $this->assertEquals(1000, $fund['balance']);
        $this->assertSame('Board', $fund['statement'][0]['party']);

        $posted = FinancialTransaction::query()->where('type', TransactionType::FUND)->sole();
        $this->assertSame($this->cashAccount->id, $posted->debit_account_id);
        $this->assertSame('Funds', $posted->creditAccount->name);
        $this->assertSame('EQUITY', $posted->creditAccount->type);
        $this->assertEquals(1000, $this->cash());
    }

    public function test_for_month_defaults_to_the_month_of_the_date_or_takes_the_one_given(): void
    {
        $fund = $this->create(['opened_on' => '2026-01-05', 'opening_amount' => null, 'cash_account_id' => null]);
        $this->entry($fund['id'], 'in', 10, '2026-02-14')->assertCreated()->assertJsonPath('data.for_month', '2026-02');
        $this->postJson("/api/v1/funds/{$fund['id']}/entries", [
            'type' => 'in', 'amount' => 10, 'transacted_on' => '2026-03-02', 'for_month' => '2026-02', 'cash_account_id' => $this->cashAccount->id,
        ])->assertCreated()->assertJsonPath('data.for_month', '2026-02');
    }

    public function test_copy_saves_money_in_for_several_providers_at_once_or_none(): void
    {
        $fund = $this->create(['opened_on' => '2026-01-05', 'opening_amount' => null, 'cash_account_id' => null]);
        $sok = FundProvider::factory()->create(['name' => 'Sok Dara']);
        $row = fn (array $extra = []) => ['amount' => 50, 'transacted_on' => '2026-03-05', 'for_month' => '2026-03', 'cash_account_id' => $this->cashAccount->id, 'fund_provider_id' => $sok->id, ...$extra];

        $this->postJson("/api/v1/funds/{$fund['id']}/entries/copy", ['entries' => [$row(), $row(['amount' => 20, 'fund_provider_id' => null, 'party' => 'Chan', 'remark' => 'March'])]])
            ->assertCreated()->assertJsonPath('data.count', 2)->assertJsonPath('data.fund.balance', 70);

        $saved = FundTransaction::query()->where('fund_id', $fund['id'])->orderBy('id')->get();
        $this->assertSame(['Sok Dara', 'Chan'], $saved->pluck('party')->all());
        $this->assertSame(['2026-03-01', '2026-03-01'], $saved->map(fn ($e) => $e->for_month->toDateString())->all());
        $this->assertSame(2, FinancialTransaction::query()->where('type', TransactionType::FUND)->count());

        // One bad row (before the fund started): nothing is saved, the error names the row.
        $this->postJson("/api/v1/funds/{$fund['id']}/entries/copy", ['entries' => [$row(), $row(['transacted_on' => '2025-12-01'])]])
            ->assertJsonValidationErrors('entries.1.transacted_on');
        $this->assertSame(2, FundTransaction::query()->where('fund_id', $fund['id'])->count());
    }

    public function test_money_in_saved_as_zero_waits_unposted_until_its_amount_is_filled_in(): void
    {
        $fund = $this->create(['opened_on' => '2026-01-05', 'opening_amount' => null, 'cash_account_id' => null]);
        $sok = FundProvider::factory()->create(['name' => 'Sok Dara']);
        $chan = FundProvider::factory()->create(['name' => 'Chan']);
        $row = fn (int $providerId, float $amount) => ['amount' => $amount, 'transacted_on' => '2026-03-05', 'for_month' => '2026-03', 'cash_account_id' => $this->cashAccount->id, 'fund_provider_id' => $providerId];

        // The Money in list saves every giver; one amount is not known yet.
        $this->postJson("/api/v1/funds/{$fund['id']}/entries/copy", ['entries' => [$row($sok->id, 50), $row($chan->id, 0)]])
            ->assertCreated()->assertJsonPath('data.count', 2)->assertJsonPath('data.fund.balance', 50);

        $zero = FundTransaction::query()->where('fund_provider_id', $chan->id)->sole();
        $this->assertNull($zero->transaction_id);
        $this->assertSame(1, FinancialTransaction::query()->where('type', TransactionType::FUND)->count());
        $this->assertEquals(50, $this->cash());

        // Filled in later: now it is posted.
        $this->putJson("/api/v1/fund-entries/{$zero->id}", [...$row($chan->id, 30)])->assertOk()->assertJsonPath('data.balance', 80);
        $this->assertNotNull($zero->fresh()->transaction_id);
        $this->assertEquals(80, $this->cash());

        // Back to 0: the posting is reversed and nothing new is posted.
        $this->putJson("/api/v1/fund-entries/{$zero->id}", [...$row($chan->id, 0)])->assertOk()->assertJsonPath('data.balance', 50);
        $this->assertNull($zero->fresh()->transaction_id);
        $this->assertEquals(50, $this->cash());

        // A zero row can be removed like any other.
        $this->deleteJson("/api/v1/fund-entries/{$zero->id}")->assertOk();
    }

    public function test_money_out_still_needs_an_amount(): void
    {
        $fund = $this->create();

        $this->entry($fund['id'], 'out', 0)->assertJsonValidationErrors('amount');
        $this->entry($fund['id'], 'in', -5)->assertJsonValidationErrors('amount');
        $this->entry($fund['id'], 'in', 0)->assertCreated()->assertJsonPath('data.posted', false);
    }

    public function test_the_type_must_come_from_the_list(): void
    {
        $this->postJson('/api/v1/funds', ['name' => 'X', 'fund_type' => 'NOPE', 'currency' => 'USD', 'opened_on' => now()->toDateString()])
            ->assertJsonValidationErrors('fund_type');
    }

    public function test_the_statement_gives_each_entry_in_dollars_and_riel_at_its_own_dates_rate(): void
    {
        CurrencyRate::factory()->create(['effective_date' => '2020-01-01', 'khr_per_usd' => 4000]);
        CurrencyRate::factory()->create(['effective_date' => now()->subDays(5)->toDateString(), 'khr_per_usd' => 4100]);
        $fund = $this->create(); // 1,000 opening, 10 days ago (4000)
        $this->entry($fund['id'], 'in', 500)->assertCreated(); // today (4100)
        $this->entry($fund['id'], 'out', 200)->assertCreated();

        $shown = $this->getJson("/api/v1/funds/{$fund['id']}")->assertOk()->json('data');
        $this->assertEquals([1000, 4000000], [$shown['statement'][0]['amount_usd'], $shown['statement'][0]['amount_khr']]);
        $this->assertEquals([1500, 6150000], [$shown['statement'][1]['balance_usd'], $shown['statement'][1]['balance_khr']]);
        $this->assertEquals([1500, 6050000], [$shown['total_in_usd'], $shown['total_in_khr']]);
        $this->assertEquals([200, 820000], [$shown['total_out_usd'], $shown['total_out_khr']]);
        $this->assertEquals([1300, 5330000], [$shown['balance_usd'], $shown['balance_khr']]);
    }

    public function test_money_in_and_out_keep_a_running_balance_and_never_go_below_zero(): void
    {
        $fund = $this->create();
        $this->entry($fund['id'], 'in', 500, party: 'Parents', remark: 'Donation')->assertCreated();
        $this->entry($fund['id'], 'out', 1200, party: 'ABC Construction', remark: 'Roof')->assertCreated()->assertJsonPath('data.party', 'ABC Construction');
        $this->entry($fund['id'], 'out', 400)->assertJsonValidationErrors('amount');

        $shown = $this->getJson("/api/v1/funds/{$fund['id']}")->assertOk()->json('data');
        $this->assertEquals(300, $shown['balance']);
        $this->assertEquals([1000, 1500, 300], array_column($shown['statement'], 'balance'));
        $this->assertEquals(300, $this->cash());
    }

    public function test_removing_entries_reverses_the_ledger_but_not_money_later_spending_needs(): void
    {
        $fund = $this->create(['opening_amount' => 100]);
        $in = $this->entry($fund['id'], 'in', 50)->assertCreated()->json('data');
        $out = $this->entry($fund['id'], 'out', 120)->assertCreated()->json('data');

        $this->deleteJson("/api/v1/fund-entries/{$in['id']}")->assertJsonValidationErrors('entry');
        $this->deleteJson("/api/v1/fund-entries/{$out['id']}")->assertOk()->assertJsonPath('data.balance', 150);
        $this->deleteJson("/api/v1/fund-entries/{$in['id']}")->assertOk()->assertJsonPath('data.balance', 100);
        $this->assertEquals(100, $this->cash());
    }

    public function test_editing_an_entry_reverses_its_ledger_entry_and_posts_the_new_amount(): void
    {
        $fund = $this->create(['opening_amount' => 100]);
        $in = $this->entry($fund['id'], 'in', 50, party: 'Parents')->assertCreated()->json('data');

        $shown = $this->putJson("/api/v1/fund-entries/{$in['id']}", [
            'amount' => 80, 'transacted_on' => now()->toDateString(), 'for_month' => now()->format('Y-m'),
            'cash_account_id' => $this->cashAccount->id, 'party' => 'Board', 'remark' => 'Fixed amount',
        ])->assertOk()->json('data');

        $this->assertEquals(180, $shown['balance']);
        $edited = collect($shown['statement'])->firstWhere('id', $in['id']);
        $this->assertEquals(80, $edited['amount']);
        $this->assertSame('Board', $edited['party']);
        $this->assertSame('Fixed amount', $edited['remark']);
        $this->assertEquals(180, $this->cash());

        $entry = FundTransaction::query()->findOrFail($in['id']);
        $this->assertSame('POSTED', FinancialTransaction::query()->findOrFail($entry->transaction_id)->status);
        $this->assertEquals(80, FinancialTransaction::query()->findOrFail($entry->transaction_id)->amount);
        $this->assertSame(1, FinancialTransaction::query()->where('reference_id', $entry->id)->where('status', 'REVERSED')->count());

        // Only the remark changed: the ledger is left alone.
        $count = FinancialTransaction::query()->count();
        $this->putJson("/api/v1/fund-entries/{$in['id']}", [
            'amount' => 80, 'transacted_on' => now()->toDateString(), 'for_month' => now()->format('Y-m'),
            'cash_account_id' => $this->cashAccount->id, 'party' => 'Board', 'remark' => 'Only the remark',
        ])->assertOk();
        $this->assertSame($count, FinancialTransaction::query()->count());
    }

    public function test_an_edit_that_would_overdraw_the_fund_is_refused(): void
    {
        $fund = $this->create(['opening_amount' => 100]);
        $in = $this->entry($fund['id'], 'in', 50)->assertCreated()->json('data');
        $out = $this->entry($fund['id'], 'out', 120)->assertCreated()->json('data');
        $row = fn (array $o = []) => ['amount' => 50, 'transacted_on' => now()->toDateString(), 'cash_account_id' => $this->cashAccount->id, ...$o];

        // Money in made smaller than later money out needs.
        $this->putJson("/api/v1/fund-entries/{$in['id']}", $row(['amount' => 10]))->assertJsonValidationErrors('amount');
        // Money out made bigger than the balance.
        $this->putJson("/api/v1/fund-entries/{$out['id']}", $row(['amount' => 151]))->assertJsonValidationErrors('amount');
        // Money out cannot take a provider.
        $this->putJson("/api/v1/fund-entries/{$out['id']}", $row(['amount' => 100, 'fund_provider_id' => 1]))->assertJsonValidationErrors('fund_provider_id');
        $this->putJson("/api/v1/fund-entries/{$out['id']}", $row(['amount' => 150, 'party' => 'Shop']))->assertOk()->assertJsonPath('data.balance', 0);
        $this->assertEquals(0, $this->cash());
    }

    public function test_closing_needs_a_zero_balance_and_a_fund_with_entries_cannot_be_deleted(): void
    {
        $fund = $this->create();
        $this->putJson("/api/v1/funds/{$fund['id']}", ['status' => 'closed'])->assertJsonValidationErrors('status');
        $this->deleteJson("/api/v1/funds/{$fund['id']}")->assertJsonValidationErrors('status');

        $this->entry($fund['id'], 'out', 1000)->assertCreated();
        $this->putJson("/api/v1/funds/{$fund['id']}", ['status' => 'closed', 'name' => 'Old building fund', 'fund_type' => 'SCHOLARSHIP'])
            ->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.fund_type', 'SCHOLARSHIP');
        $this->entry($fund['id'], 'in', 10)->assertJsonValidationErrors('status');

        $empty = $this->create(['currency' => 'KHR', 'opening_amount' => null, 'cash_account_id' => null]);
        $this->deleteJson("/api/v1/funds/{$empty['id']}")->assertNoContent();
    }

    public function test_money_in_and_out_lists_every_funds_entries_with_totals_and_excel(): void
    {
        CurrencyRate::factory()->create(['effective_date' => '2020-01-01', 'khr_per_usd' => 4000]);
        $usd = $this->create(); // 1,000 in, 10 days ago
        $khr = $this->create(['name' => 'Scholarship fund', 'fund_type' => 'SCHOLARSHIP', 'currency' => 'KHR', 'opening_amount' => 400000]);
        $this->entry($usd['id'], 'out', 200, null, 'Builder', 'Cement')->assertCreated();
        $this->entry($khr['id'], 'out', 40000, null, 'Shop', 'Books')->assertCreated();

        $out = $this->getJson('/api/v1/fund-entries?type=out')->assertOk();
        $this->assertSame(['Shop', 'Builder'], array_column($out->json('data'), 'party'));
        $this->assertSame('Scholarship fund', $out->json('data.0.fund.name'));
        $this->assertEquals([10, 40000], [$out->json('data.0.amount_usd'), $out->json('data.0.amount_khr')]);
        $this->assertEquals([2, 210, 840000], [$out->json('meta.totals.out_count'), $out->json('meta.totals.out_usd'), $out->json('meta.totals.out_khr')]);
        $this->assertEquals(0, $out->json('meta.totals.in_count'));

        $all = $this->getJson('/api/v1/fund-entries')->assertOk();
        $this->assertSame(4, $all->json('meta.totals.count'));
        $this->assertEquals([1100, 4400000], [$all->json('meta.totals.in_usd'), $all->json('meta.totals.in_khr')]);

        $this->assertCount(1, $this->getJson('/api/v1/fund-entries?search=cement')->json('data'));
        $this->assertCount(1, $this->getJson("/api/v1/fund-entries?type=out&fund_id={$usd['id']}")->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/fund-entries?type=out&fund_type=SCHOLARSHIP')->json('data'));
        $this->assertCount(0, $this->getJson('/api/v1/fund-entries?type=out&date_to='.now()->subDays(1)->toDateString())->json('data'));
        $this->assertCount(2, $this->getJson('/api/v1/fund-entries?for_month='.now()->format('Y-m').'&type=out')->json('data'));

        $this->get('/api/v1/fund-entries/excel?type=out')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_with_no_exchange_rate_a_khr_funds_riel_totals_are_still_added_up(): void
    {
        $khr = $this->create(['name' => 'Riel fund', 'currency' => 'KHR', 'opening_amount' => 100000]);
        $this->entry($khr['id'], 'out', 20000, null, 'Shop')->assertCreated();
        $this->entry($khr['id'], 'out', 30000, null, 'Market')->assertCreated();

        $totals = $this->getJson('/api/v1/fund-entries?type=out')->assertOk()->json('meta.totals');
        // No rate: no dollars, but the riel are known.
        $this->assertEquals([2, null, 50000], [$totals['out_count'], $totals['out_usd'], $totals['out_khr']]);
    }

    public function test_money_in_and_out_as_a_pdf(): void
    {
        CurrencyRate::factory()->create(['effective_date' => '2020-01-01', 'khr_per_usd' => 4000]);
        $khr = $this->create(['name' => 'Scholarship fund', 'fund_type' => 'SCHOLARSHIP', 'currency' => 'KHR', 'opening_amount' => 400000]);
        $this->entry($khr['id'], 'out', 40000, null, 'Book shop', 'Books')->assertCreated();

        $list = $this->getJson('/api/v1/fund-entries?type=out')->assertOk();
        $rows = array_map(fn (array $r) => [
            'date' => $r['transacted_on'], 'for_month' => substr((string) $r['for_month'], 0, 7), 'type' => $r['type'],
            'fund_no' => $r['fund']['fund_no'], 'fund_name' => $r['fund']['name'], 'currency' => $r['fund']['currency'],
            'party' => $r['party'], 'remark' => $r['remark'], 'amount' => (float) $r['amount'],
            'amount_usd' => $r['amount_usd'], 'amount_khr' => $r['amount_khr'],
        ], $list->json('data'));
        $html = app(FundEntriesPdf::class)->html($rows, $list->json('meta.totals'), ['type' => 'out', 'fund_type_name' => 'Scholarship']);

        // An expense report: each amount in its fund's currency, the total per currency.
        $this->assertStringContainsString(__('fund.report_out'), $html);
        $this->assertStringContainsString('Book shop', $html);
        $this->assertSame(2, substr_count($html, '40,000')); // the row and the total
        $this->assertStringNotContainsString('$10.00', $html);
        $this->assertStringNotContainsString(__('fund.money_in'), $html); // money out only: no type column
        $this->assertStringContainsString('Scholarship', $html);
        $this->assertEquals(['KHR' => 40000], $list->json('meta.totals.out_by_currency'));

        if (file_exists(config('services.browsershot.chrome_path') ?: '/usr/bin/chromium')) {
            $response = $this->get('/api/v1/fund-entries/pdf?type=out')->assertOk();
            $response->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
    }

    public function test_list_filters_summary_and_cash_flow(): void
    {
        $this->create(['opened_on' => now()->toDateString()]);
        $other = $this->create(['name' => 'Scholarship fund', 'fund_type' => 'SCHOLARSHIP', 'currency' => 'KHR', 'opening_amount' => 40000, 'opened_on' => now()->toDateString()]);
        $this->entry($other['id'], 'out', 10000)->assertCreated();

        $this->getJson('/api/v1/funds?search=scholar')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/funds?filter[fund_type]=BUILDING')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Building fund');
        $this->getJson('/api/v1/funds/summary')->assertOk()
            ->assertJsonPath('data.0.currency', 'USD')->assertJsonPath('data.0.balance', 1000)
            ->assertJsonPath('data.1.currency', 'KHR')->assertJsonPath('data.1.balance', 30000)
            ->assertJsonPath('data.1.total_in', 40000)->assertJsonPath('data.1.total_out', 10000);
        $kh = $this->getJson('/api/v1/funds?search=scholar')->json('data.0');
        $this->assertEquals([40000, 10000], [$kh['total_in_khr'], $kh['total_out_khr']]);

        $today = now()->toDateString();
        $flow = $this->getJson("/api/v1/accounting/reports/cash-flow?date_from={$today}&date_to={$today}")->assertOk()->json('data');
        $this->assertEquals(41000, $flow['fund_in']);
        $this->assertEquals(10000, $flow['fund_out']);
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        $fund = Fund::factory()->create();
        $this->actingAsAdminWithPermissions([Permissions::FUNDS_VIEW]);

        $this->getJson('/api/v1/funds')->assertOk();
        $this->postJson('/api/v1/funds', ['name' => 'X'])->assertForbidden();
        $this->entry($fund->id, 'in', 10)->assertForbidden();
        $this->putJson("/api/v1/funds/{$fund->id}", ['name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/v1/funds/{$fund->id}")->assertForbidden();

        $this->actingAsAdminWithPermissions([]);
        $this->getJson('/api/v1/funds')->assertForbidden();
    }
}
