<?php

declare(strict_types=1);

namespace Tests\Feature\Fund;

use App\Models\FundProvider;
use App\Models\FundProviderDuty;
use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Services\Fund\FundUnpaidDutyReport;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasChartOfAccounts;
use Tests\TestCase;

/**
 * Fund > Reports > Unpaid duty: one row per duty provider per month they
 * did not fully give to the duty's fund, up to this month.
 */
class FundUnpaidDutyTest extends TestCase
{
    use HasAcademicAdmin, HasChartOfAccounts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions([Permissions::FUNDS_VIEW, Permissions::FUNDS_CREATE]);
        $this->setUpChartOfAccounts();
        $category = LookupCategory::query()->create(['code' => 'FUND_TYPE', 'name' => 'Fund Type']);
        LookupValue::query()->create(['lookup_category_id' => $category->id, 'code' => 'WELFARE', 'sort_order' => 0]);
        LookupValue::query()->create(['lookup_category_id' => $category->id, 'code' => 'BUILDING', 'sort_order' => 1]);
    }

    private function fund(string $name, string $type = 'WELFARE'): array
    {
        return $this->postJson('/api/v1/funds', [
            'name' => $name, 'fund_type' => $type, 'currency' => 'USD', 'opened_on' => now()->subYear()->toDateString(),
        ])->assertCreated()->json('data');
    }

    private function moneyIn(int $fundId, int $providerId, float $amount, string $forMonth): TestResponse
    {
        return $this->postJson("/api/v1/funds/{$fundId}/entries", [
            'type' => 'in', 'amount' => $amount, 'transacted_on' => now()->toDateString(), 'for_month' => $forMonth,
            'cash_account_id' => $this->cashAccount->id, 'fund_provider_id' => $providerId,
        ])->assertCreated();
    }

    public function test_it_lists_each_month_a_duty_provider_did_not_fully_give(): void
    {
        $welfare = $this->fund('Welfare');
        $building = $this->fund('Building', 'BUILDING');
        $sok = FundProvider::factory()->create(['name' => 'Sok', 'phone' => '012111222']);
        $quiet = FundProvider::factory()->create(['name' => 'Quiet']);
        [$m3, $m2, $m1, $m0] = [now()->subMonths(3)->format('Y-m'), now()->subMonths(2)->format('Y-m'), now()->subMonth()->format('Y-m'), now()->format('Y-m')];

        FundProviderDuty::query()->create(['fund_provider_id' => $sok->id, 'fund_id' => $welfare['id'], 'amount' => 10, 'from_month' => "{$m2}-01"]);
        FundProviderDuty::query()->create(['fund_provider_id' => $quiet->id, 'fund_id' => $welfare['id'], 'amount' => 5, 'from_month' => "{$m0}-01"]);
        // Paid in full, paid in part, and paid to another fund (doesn't count).
        $this->moneyIn($welfare['id'], $sok->id, 10, $m2);
        $this->moneyIn($welfare['id'], $sok->id, 4, $m1);
        $this->moneyIn($building['id'], $sok->id, 10, $m0);

        $data = $this->getJson('/api/v1/fund-reports/unpaid-duty')->assertOk()->json('data');

        // Starts at the first duty's month, ends this month.
        $this->assertSame([$m2, $m0], [$data['from_month'], $data['to_month']]);
        $this->assertSame(
            [[$m1, 'Sok', 'partly_paid', 10.0, 4.0, 6.0], [$m0, 'Quiet', 'unpaid', 5.0, 0.0, 5.0], [$m0, 'Sok', 'unpaid', 10.0, 0.0, 10.0]],
            array_map(fn ($r) => [$r['month'], $r['name'], $r['status'], (float) $r['due'], (float) $r['given'], (float) $r['owes']], $data['rows']),
        );
        $this->assertSame('Welfare', $data['rows'][0]['fund_name']);
        $this->assertSame('012111222', $data['rows'][0]['phone']);
        $this->assertEquals(['currency' => 'USD', 'owes' => 21, 'rows' => 3, 'providers' => 2], $data['totals'][0]);

        // A later month is never owed yet; an earlier from month has no duty.
        $next = now()->addMonth()->format('Y-m');
        $this->assertSame($m0, $this->getJson("/api/v1/fund-reports/unpaid-duty?from_month={$m3}&to_month={$next}")->json('data.to_month'));
        $this->assertCount(3, $this->getJson("/api/v1/fund-reports/unpaid-duty?from_month={$m3}&to_month={$next}")->json('data.rows'));

        // Filters.
        $this->assertSame(['Quiet'], array_column($this->getJson("/api/v1/fund-reports/unpaid-duty?fund_provider_id={$quiet->id}")->json('data.rows'), 'name'));
        $this->assertSame([], $this->getJson("/api/v1/fund-reports/unpaid-duty?fund_id={$building['id']}")->json('data.rows'));
        $this->assertSame([], $this->getJson('/api/v1/fund-reports/unpaid-duty?fund_type=BUILDING')->json('data.rows'));
        $this->assertCount(3, $this->getJson('/api/v1/fund-reports/unpaid-duty?fund_type=WELFARE')->json('data.rows'));
        $this->assertCount(1, $this->getJson("/api/v1/fund-reports/unpaid-duty?from_month={$m1}&to_month={$m1}")->json('data.rows'));

        // Paying the rest clears the month.
        $this->moneyIn($welfare['id'], $sok->id, 6, $m1);
        $this->assertCount(2, $this->getJson('/api/v1/fund-reports/unpaid-duty')->json('data.rows'));

        $this->get('/api/v1/fund-reports/unpaid-duty/excel')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_it_needs_funds_view(): void
    {
        $this->actingAsAdminWithPermissions([]);

        $this->getJson('/api/v1/fund-reports/unpaid-duty')->assertForbidden();
        $this->get('/api/v1/fund-reports/unpaid-duty/excel')->assertForbidden();
    }

    public function test_money_in_can_list_who_owes_for_a_month_still_to_come(): void
    {
        $welfare = $this->fund('Welfare');
        $sok = FundProvider::factory()->create(['name' => 'Sok']);
        $paid = FundProvider::factory()->create(['name' => 'Paid ahead']);
        $next = now()->addMonth()->format('Y-m');
        FundProviderDuty::query()->create(['fund_provider_id' => $sok->id, 'fund_id' => $welfare['id'], 'amount' => 10, 'from_month' => now()->format('Y-m').'-01']);
        FundProviderDuty::query()->create(['fund_provider_id' => $paid->id, 'fund_id' => $welfare['id'], 'amount' => 5, 'from_month' => now()->format('Y-m').'-01']);
        $this->moneyIn($welfare['id'], $paid->id, 5, $next);

        $data = $this->getJson("/api/v1/fund-reports/unpaid-duty?fund_id={$welfare['id']}&from_month={$next}&to_month={$next}&include_future=1")->assertOk()->json('data');

        $this->assertSame([$next, $next], [$data['from_month'], $data['to_month']]);
        $this->assertSame([[$next, 'Sok', 10.0]], array_map(fn ($r) => [$r['month'], $r['name'], (float) $r['owes']], $data['rows']));
    }

    public function test_money_in_lists_paid_duty_providers_and_a_zero_still_to_fill_in(): void
    {
        $welfare = $this->fund('Welfare');
        $m0 = now()->format('Y-m');
        $paid = FundProvider::factory()->create(['name' => 'A paid']);
        $part = FundProvider::factory()->create(['name' => 'B part']);
        $zero = FundProvider::factory()->create(['name' => 'C zero']);
        foreach ([$paid, $part, $zero] as $p) {
            FundProviderDuty::query()->create(['fund_provider_id' => $p->id, 'fund_id' => $welfare['id'], 'amount' => 10, 'from_month' => "{$m0}-01"]);
        }
        $this->moneyIn($welfare['id'], $paid->id, 10, $m0);
        $this->moneyIn($welfare['id'], $part->id, 4, $m0);
        $this->moneyIn($welfare['id'], $zero->id, 0, $m0);

        $url = "/api/v1/fund-reports/unpaid-duty?fund_id={$welfare['id']}&from_month={$m0}&to_month={$m0}";
        $rows = fn (string $q) => array_map(fn ($r) => [$r['name'], $r['status'], (float) $r['owes'], $r['waiting']], $this->getJson($url.$q)->assertOk()->json('data.rows'));

        // The report leaves the paid one out; Money in asks for it too.
        $this->assertSame([['B part', 'partly_paid', 6.0, false], ['C zero', 'unpaid', 10.0, true]], $rows(''));
        $this->assertSame([['A paid', 'paid', 0.0, false], ['B part', 'partly_paid', 6.0, false], ['C zero', 'unpaid', 10.0, true]], $rows('&include_paid=1'));
        // Nothing is owed by the paid one, so totals are the same either way.
        $this->assertEquals(16, $this->getJson($url.'&include_paid=1')->json('data.totals.0.owes'));
    }

    public function test_the_pdf_lists_who_has_not_paid_by_name_then_month_from_each_duty_start(): void
    {
        $welfare = $this->fund('Welfare');
        [$m2, $m1, $m0] = [now()->subMonths(2)->format('Y-m'), now()->subMonth()->format('Y-m'), now()->format('Y-m')];
        $zed = FundProvider::factory()->create(['name' => 'Zed']);
        $amy = FundProvider::factory()->create(['name' => 'Amy']);
        $paid = FundProvider::factory()->create(['name' => 'Paid all']);
        FundProviderDuty::query()->create(['fund_provider_id' => $zed->id, 'fund_id' => $welfare['id'], 'amount' => 10, 'from_month' => "{$m2}-01"]);
        // Amy's duty starts later: her earlier months are not owed.
        FundProviderDuty::query()->create(['fund_provider_id' => $amy->id, 'fund_id' => $welfare['id'], 'amount' => 5, 'from_month' => "{$m1}-01"]);
        FundProviderDuty::query()->create(['fund_provider_id' => $paid->id, 'fund_id' => $welfare['id'], 'amount' => 5, 'from_month' => "{$m0}-01"]);
        $this->moneyIn($welfare['id'], $paid->id, 5, $m0);
        $this->moneyIn($welfare['id'], $zed->id, 10, $m1);

        $report = app(FundUnpaidDutyReport::class);
        $html = $report->html($report->build([]), []);
        // The period in the heading has month labels too: look in the table only.
        $body = substr($html, strpos($html, '<tbody>'));

        // Amy first (by name), then Zed; each one's months in order; nobody who paid in full.
        $label = fn (string $m) => Carbon::createFromFormat('Y-m-d', $m.'-01')->format('m-Y');
        $order = array_map(fn (string $text) => strpos($body, $text), ['Amy', $label($m1), 'Zed', $label($m2)]);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
        $this->assertStringNotContainsString('Paid all', $html);
        $this->assertSame(2, substr_count($body, '$5.00</strong>')); // Amy: two months of 5
        $this->assertStringContainsString('$30.00', $html); // Zed 20 + Amy 10

        if (file_exists(config('services.browsershot.chrome_path') ?: '/usr/bin/chromium')) {
            $response = $this->get('/api/v1/fund-reports/unpaid-duty/pdf?fund_type=WELFARE&fund_type_name=Welfare')->assertOk();
            $response->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
    }

    public function test_the_paid_pdf_lists_who_has_paid_in_full_with_what_was_given(): void
    {
        $welfare = $this->fund('Welfare');
        [$m1, $m0] = [now()->subMonth()->format('Y-m'), now()->format('Y-m')];
        $bob = FundProvider::factory()->create(['name' => 'Bob']);
        $amy = FundProvider::factory()->create(['name' => 'Amy']);
        $owing = FundProvider::factory()->create(['name' => 'Still owing']);
        FundProviderDuty::query()->create(['fund_provider_id' => $bob->id, 'fund_id' => $welfare['id'], 'amount' => 10, 'from_month' => "{$m1}-01"]);
        FundProviderDuty::query()->create(['fund_provider_id' => $amy->id, 'fund_id' => $welfare['id'], 'amount' => 7, 'from_month' => "{$m0}-01"]);
        FundProviderDuty::query()->create(['fund_provider_id' => $owing->id, 'fund_id' => $welfare['id'], 'amount' => 5, 'from_month' => "{$m0}-01"]);
        $this->moneyIn($welfare['id'], $bob->id, 10, $m1);
        $this->moneyIn($welfare['id'], $bob->id, 10, $m0);
        $this->moneyIn($welfare['id'], $amy->id, 7, $m0);
        $this->moneyIn($welfare['id'], $owing->id, 2, $m0); // partly: not in the paid list

        $report = app(FundUnpaidDutyReport::class);
        $html = $report->html($report->build(['include_paid' => true]), [], FundUnpaidDutyReport::SHOW_PAID);
        $body = substr($html, strpos($html, '<tbody>'));

        $this->assertStringContainsString(__('fund_report.paid_duty_title'), $html);
        $this->assertStringNotContainsString('Still owing', $html);
        $this->assertLessThan(strpos($body, 'Bob'), strpos($body, 'Amy'));
        $this->assertStringContainsString('$27.00', $html); // 10 + 10 + 7 paid
        // Each paid month shows the day it was given.
        $this->assertSame(3, substr_count(strstr($body, '</tbody>', true), now()->format('d-m-Y')));

        // Paid and unpaid together: everyone, each month with its status, totals of both.
        $all = $report->html($report->build(['include_paid' => true]), [], FundUnpaidDutyReport::SHOW_ALL);
        $allBody = substr($all, strpos($all, '<tbody>'));
        $this->assertStringContainsString(__('fund_report.all_duty_title'), $all);
        $this->assertStringContainsString('Still owing', $allBody);
        $this->assertStringContainsString(__('fund_report.status_partly_paid'), $allBody);
        $this->assertSame(4, substr_count(strstr($allBody, '</tbody>', true), now()->format('d-m-Y'))); // the part payment has a date too
        $this->assertStringContainsString('$29.00', $all); // total paid: 10 + 10 + 7 + 2
        $this->assertStringContainsString('$3.00', $all); // total still owed: 5 - 2

        // Money in that no duty month counts is listed after, with why, so the totals add up.
        $stranger = FundProvider::factory()->create(['name' => 'No duty giver']);
        $this->moneyIn($welfare['id'], $stranger->id, 4, $m0);
        $this->moneyIn($welfare['id'], $amy->id, 7, now()->addMonth()->format('Y-m')); // paid ahead
        $this->moneyIn($welfare['id'], $amy->id, 1, $m1); // before her duty starts
        $this->postJson("/api/v1/funds/{$welfare['id']}/entries", [
            'type' => 'in', 'amount' => 8, 'transacted_on' => now()->toDateString(), 'for_month' => $m0,
            'cash_account_id' => $this->cashAccount->id, 'party' => 'A visitor',
        ])->assertCreated();

        $built = $report->build(['include_paid' => true]);
        $not = $report->notCounted($built, []);
        $this->assertEqualsCanonicalizing(
            [['No duty giver', 'no_duty', 4.0], ['Amy', 'after_period', 7.0], ['Amy', 'before_duty', 1.0], ['A visitor', 'no_provider', 8.0]],
            array_map(fn (array $r) => [$r['giver'], $r['reason'], $r['amount']], $not['rows']),
        );
        $this->assertEquals([['currency' => 'USD', 'counted' => 29.0, 'not_counted' => 20.0, 'all' => 49.0]], $not['totals']);
        $all = $report->html($built, [], FundUnpaidDutyReport::SHOW_ALL);
        $this->assertStringContainsString(__('fund_report.not_counted_title'), $all);
        $this->assertStringContainsString('A visitor', $all);
        $this->assertStringContainsString('$49.00', $all);
        // Only the Paid & unpaid PDF has it.
        $this->assertStringNotContainsString(__('fund_report.not_counted_title'), $report->html($built, [], FundUnpaidDutyReport::SHOW_PAID));

        if (file_exists(config('services.browsershot.chrome_path') ?: '/usr/bin/chromium')) {
            foreach (['paid', 'all'] as $show) {
                $response = $this->get("/api/v1/fund-reports/unpaid-duty/pdf?show={$show}")->assertOk();
                $this->assertStringStartsWith('%PDF-', $response->getContent());
            }
        }
    }
}
