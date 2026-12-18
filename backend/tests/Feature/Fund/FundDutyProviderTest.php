<?php

declare(strict_types=1);

namespace Tests\Feature\Fund;

use App\Models\FundProvider;
use App\Models\FundProviderDuty;
use App\Models\FundTransaction;
use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Models\Staff;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasChartOfAccounts;
use Tests\TestCase;

/**
 * Fund > Providers: a provider added from staff (name, gender and phone
 * follow the staff record), and a duty provider who gives a set amount to a
 * fund every month from a month — Providers by month shows what they owe.
 */
class FundDutyProviderTest extends TestCase
{
    use HasAcademicAdmin, HasChartOfAccounts, RefreshDatabase;

    private const ALL = [Permissions::FUNDS_VIEW, Permissions::FUNDS_CREATE, Permissions::FUNDS_UPDATE, Permissions::FUNDS_DELETE];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions(self::ALL);
        $this->setUpChartOfAccounts();
        $category = LookupCategory::query()->create(['code' => 'FUND_TYPE', 'name' => 'Fund Type']);
        LookupValue::query()->create(['lookup_category_id' => $category->id, 'code' => 'WELFARE', 'sort_order' => 0]);
        LookupValue::query()->create(['lookup_category_id' => $category->id, 'code' => 'BUILDING', 'sort_order' => 1]);
    }

    private function fund(array $overrides = []): array
    {
        return $this->postJson('/api/v1/funds', [
            'name' => 'Welfare', 'fund_type' => 'WELFARE', 'currency' => 'USD',
            'opened_on' => now()->subYear()->toDateString(), ...$overrides,
        ])->assertCreated()->json('data');
    }

    private function moneyIn(int $fundId, array $data): TestResponse
    {
        return $this->postJson("/api/v1/funds/{$fundId}/entries", [
            'type' => 'in', 'amount' => 10, 'transacted_on' => now()->toDateString(), 'cash_account_id' => $this->cashAccount->id, ...$data,
        ]);
    }

    private function dara(): Staff
    {
        return Staff::factory()->create([
            'first_name' => 'Dara', 'last_name' => 'Sok', 'gender' => 'male', 'phone' => '012345678',
            'employee_code' => 'E0007', 'status' => Staff::STATUS_ACTIVE,
        ]);
    }

    public function test_a_provider_is_added_from_staff_and_follows_the_staff_record(): void
    {
        $dara = $this->dara();
        $fund = $this->fund();
        // Money in Dara gave as staff before becoming a provider.
        $this->moneyIn($fund['id'], ['staff_id' => $dara->id, 'amount' => 30])->assertCreated();

        $this->assertContains($dara->id, array_column($this->getJson('/api/v1/fund-providers/staff-options')->assertOk()->json('data'), 'id'));

        $provider = $this->postJson('/api/v1/fund-providers', ['staff_id' => $dara->id, 'notes' => 'Teacher'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Dara Sok')
            ->assertJsonPath('data.gender', 'male')
            ->assertJsonPath('data.phone', '012345678')
            ->assertJsonPath('data.staff_id', $dara->id)
            ->assertJsonPath('data.employee_code', 'E0007')
            ->assertJsonPath('data.notes', 'Teacher')
            ->json('data');

        // Their earlier money in now counts under the provider.
        $this->assertSame(1, FundTransaction::query()->where('fund_provider_id', $provider['id'])->count());
        $this->getJson('/api/v1/fund-providers')->assertOk()->assertJsonPath('data.0.given.USD', 30);

        // Only once, and no longer offered.
        $this->postJson('/api/v1/fund-providers', ['staff_id' => $dara->id])->assertJsonValidationErrors('staff_id');
        $this->assertNotContains($dara->id, array_column($this->getJson('/api/v1/fund-providers/staff-options')->json('data'), 'id'));

        // Name, gender and phone come from staff: edits to them are ignored, others are kept.
        $this->putJson("/api/v1/fund-providers/{$provider['id']}", ['name' => 'Other', 'phone' => '099', 'address' => 'Phnom Penh'])
            ->assertOk()->assertJsonPath('data.name', 'Dara Sok')->assertJsonPath('data.phone', '012345678')->assertJsonPath('data.address', 'Phnom Penh');

        // A change on the staff record reaches the provider.
        $dara->update(['last_name' => 'Chan', 'phone' => '011111111']);
        $this->assertDatabaseHas('fund_providers', ['id' => $provider['id'], 'name' => 'Dara Chan', 'phone' => '011111111'], 'tenant');
    }

    public function test_money_in_from_a_staff_member_who_is_a_provider_counts_as_that_provider(): void
    {
        $dara = $this->dara();
        $fund = $this->fund();
        $provider = FundProvider::query()->create([...FundProvider::staffDetails($dara), 'staff_id' => $dara->id]);

        $this->moneyIn($fund['id'], ['staff_id' => $dara->id])->assertCreated()
            ->assertJsonPath('data.staff_id', $dara->id);
        $this->moneyIn($fund['id'], ['fund_provider_id' => $provider->id])->assertCreated();

        $this->assertSame(2, FundTransaction::query()->where('fund_provider_id', $provider->id)->where('staff_id', $dara->id)->count());
        $this->assertSame($provider->id, collect($this->getJson('/api/v1/funds/staff-options')->json('data'))->firstWhere('id', $dara->id)['provider_id']);
    }

    public function test_duties_are_set_from_a_month_without_overlaps(): void
    {
        $fund = $this->fund();
        $provider = FundProvider::factory()->create(['name' => 'Sok']);
        $url = "/api/v1/fund-providers/{$provider->id}/duties";

        $first = $this->postJson($url, ['fund_id' => $fund['id'], 'amount' => 10, 'from_month' => '2026-01', 'to_month' => '2026-06'])
            ->assertCreated()->assertJsonPath('data.amount', 10)->assertJsonPath('data.fund.name', 'Welfare')
            ->assertJsonPath('data.from_month', '2026-01')->assertJsonPath('data.to_month', '2026-06')->json('data');

        // Overlapping the same fund, or ending before it starts, is refused.
        $this->postJson($url, ['fund_id' => $fund['id'], 'amount' => 12, 'from_month' => '2026-06'])->assertJsonValidationErrors('from_month');
        $this->postJson($url, ['fund_id' => $fund['id'], 'amount' => 12, 'from_month' => '2026-09', 'to_month' => '2026-08'])->assertJsonValidationErrors('to_month');
        $this->postJson($url, ['fund_id' => $fund['id'], 'amount' => 0, 'from_month' => '2026-07'])->assertJsonValidationErrors('amount');

        // A new amount from July, with no end.
        $this->postJson($url, ['fund_id' => $fund['id'], 'amount' => 12, 'from_month' => '2026-07'])->assertCreated()->assertJsonPath('data.to_month', null);

        // Another fund may run at the same time; a closed fund can't be picked.
        $building = $this->fund(['name' => 'Building', 'fund_type' => 'BUILDING']);
        $this->postJson($url, ['fund_id' => $building['id'], 'amount' => 5, 'from_month' => '2026-03'])->assertCreated();
        $closed = $this->fund(['name' => 'Old', 'fund_type' => 'BUILDING']);
        $this->putJson("/api/v1/funds/{$closed['id']}", ['status' => 'closed'])->assertOk();
        $this->postJson($url, ['fund_id' => $closed['id'], 'amount' => 5, 'from_month' => '2026-03'])->assertJsonValidationErrors('fund_id');

        // Editing a period may keep its own months.
        $this->putJson("/api/v1/fund-provider-duties/{$first['id']}", ['fund_id' => $fund['id'], 'amount' => 11, 'from_month' => '2026-01', 'to_month' => '2026-06'])
            ->assertOk()->assertJsonPath('data.amount', 11);

        $list = $this->getJson('/api/v1/fund-providers?filter[duty]=true')->assertOk();
        $this->assertSame([$provider->id], array_column($list->json('data'), 'id'));
        $this->assertCount(3, $list->json('data.0.duties'));
        // This month: Welfare from July (12) and Building from March (5), by start month.
        $this->assertSame([5.0, 12.0], array_map('floatval', array_column($list->json('data.0.current_duties'), 'amount')));

        // A fund that has duties can't be deleted; the duty can.
        $this->deleteJson("/api/v1/funds/{$building['id']}")->assertJsonValidationErrors('status');
        $buildingDuty = FundProviderDuty::query()->where('fund_id', $building['id'])->sole();
        $this->deleteJson("/api/v1/fund-provider-duties/{$buildingDuty->id}")->assertNoContent();
        $this->deleteJson("/api/v1/funds/{$building['id']}")->assertNoContent();
    }

    public function test_providers_by_month_shows_what_a_duty_provider_still_owes(): void
    {
        $fund = $this->fund();
        $sok = FundProvider::factory()->create(['name' => 'Sok', 'code' => 'P00001']);
        $quiet = FundProvider::factory()->create(['name' => 'Quiet']);
        [$m2, $m1, $m0, $next] = [now()->subMonths(2)->format('Y-m'), now()->subMonth()->format('Y-m'), now()->format('Y-m'), now()->addMonth()->format('Y-m')];

        FundProviderDuty::query()->create(['fund_provider_id' => $sok->id, 'fund_id' => $fund['id'], 'amount' => 10, 'from_month' => "{$m2}-01"]);
        FundProviderDuty::query()->create(['fund_provider_id' => $quiet->id, 'fund_id' => $fund['id'], 'amount' => 5, 'from_month' => "{$m0}-01"]);
        $this->moneyIn($fund['id'], ['fund_provider_id' => $sok->id, 'amount' => 10, 'for_month' => $m2])->assertCreated();
        $this->moneyIn($fund['id'], ['fund_provider_id' => $sok->id, 'amount' => 4, 'for_month' => $m1])->assertCreated();

        $data = $this->getJson("/api/v1/fund-reports/providers-by-month?from_month={$m2}&to_month={$next}")->assertOk()->json('data');
        $rows = collect($data['rows'])->keyBy('name');

        // Sok: paid month 1, short 6 in month 2, nothing this month; next month isn't owed yet.
        $this->assertEquals([$m2 => 10, $m1 => 10, $m0 => 10, $next => 10], $rows['Sok']['due']);
        $this->assertEquals(16, $rows['Sok']['owed']);
        $this->assertSame(2, $rows['Sok']['owed_months']);
        // Quiet gave nothing but still has a row.
        $this->assertEquals(0, $rows['Quiet']['total']);
        $this->assertEquals(5, $rows['Quiet']['owed']);
        $this->assertEquals(21, $data['totals'][0]['owed']);

        // A provider who is not on duty has no due.
        $other = FundProvider::factory()->create(['name' => 'Other']);
        $this->moneyIn($fund['id'], ['fund_provider_id' => $other->id, 'for_month' => $m0])->assertCreated();
        $other = collect($this->getJson("/api/v1/fund-reports/providers-by-month?from_month={$m2}&to_month={$m0}")->json('data.rows'))->firstWhere('name', 'Other');
        $this->assertNull($other['due']);
        $this->assertEquals(0, $other['owed']);

        // Staff only: duties are left out.
        $this->assertSame([], $this->getJson("/api/v1/fund-reports/providers-by-month?from_month={$m2}&to_month={$m0}&who=staff")->json('data.rows'));

        $this->get("/api/v1/fund-reports/providers-by-month/excel?from_month={$m2}&to_month={$m0}")->assertOk();
    }

    public function test_duties_need_funds_update(): void
    {
        $fund = $this->fund();
        $provider = FundProvider::factory()->create();
        $this->actingAsAdminWithPermissions([Permissions::FUNDS_VIEW]);

        $this->postJson("/api/v1/fund-providers/{$provider->id}/duties", ['fund_id' => $fund['id'], 'amount' => 5, 'from_month' => '2026-01'])->assertForbidden();
        $this->getJson('/api/v1/fund-providers/staff-options')->assertForbidden();
    }
}
