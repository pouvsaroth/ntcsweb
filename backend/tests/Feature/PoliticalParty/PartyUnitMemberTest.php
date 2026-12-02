<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\PartyBranch;
use App\Models\PartyUnit;
use App\Models\Staff;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Political Party > Party Structure: HRM staff in each box, per branch for per-branch boxes. */
class PartyUnitMemberTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const ALL = [Permissions::PARTY_STRUCTURE_VIEW, Permissions::PARTY_STRUCTURE_CREATE, Permissions::PARTY_STRUCTURE_UPDATE, Permissions::PARTY_STRUCTURE_DELETE];

    private PartyUnit $president;

    private PartyUnit $committee;

    private PartyUnit $chair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions(self::ALL);

        $congress = PartyUnit::query()->create(['name_km' => 'សមាជ', 'kind' => 'body']);
        $this->president = PartyUnit::query()->create(['name_km' => 'ប្រធាន', 'kind' => 'person', 'parent_id' => $congress->id]);
        $this->committee = PartyUnit::query()->create(['name_km' => 'គណៈកម្មាធិការ', 'kind' => 'body', 'parent_id' => $congress->id, 'per_branch' => true]);
        $this->chair = PartyUnit::query()->create(['name_km' => 'ប្រធានគណៈកម្មាធិការ', 'kind' => 'person', 'parent_id' => $this->committee->id]);
    }

    private function add(array $overrides)
    {
        return $this->postJson('/api/v1/party-unit-members', ['role' => 'member', ...$overrides]);
    }

    public function test_members_of_a_box_show_on_the_chart_in_role_order(): void
    {
        $dara = Staff::factory()->create(['first_name' => 'Dara', 'last_name' => 'Sok']);
        $vanna = Staff::factory()->create(['first_name' => 'Vanna', 'last_name' => 'Chan']);

        $this->add(['party_unit_id' => $this->president->id, 'staff_id' => $vanna->id, 'role' => 'deputy'])->assertCreated();
        $this->add(['party_unit_id' => $this->president->id, 'staff_id' => $dara->id, 'role' => 'head', 'title' => 'President', 'started_on' => '2026-01-01'])
            ->assertCreated()->assertJsonPath('data.staff.name', 'Dara Sok')->assertJsonPath('data.branch', null);

        $list = $this->getJson("/api/v1/party-unit-members?unit_id={$this->president->id}")->assertOk()->json('data');
        $this->assertSame(['head', 'deputy'], array_column($list, 'role'));

        $box = collect($this->getJson('/api/v1/party-units')->json('data'))->firstWhere('id', $this->president->id);
        $this->assertSame(['Dara Sok', 'Vanna Chan'], array_column($box['members'], 'name'));
        $this->assertSame(2, $box['member_count']);
    }

    public function test_a_per_branch_box_keeps_its_members_per_branch(): void
    {
        $north = PartyBranch::factory()->create(['name' => 'North']);
        $south = PartyBranch::factory()->create(['name' => 'South']);
        $dara = Staff::factory()->create(['first_name' => 'Dara']);

        $this->add(['party_unit_id' => $this->chair->id, 'staff_id' => $dara->id])->assertUnprocessable()->assertJsonValidationErrors('party_branch_id');
        $this->add(['party_unit_id' => $this->chair->id, 'staff_id' => $dara->id, 'party_branch_id' => $north->id, 'role' => 'head'])
            ->assertCreated()->assertJsonPath('data.branch.name', 'North');

        $this->assertCount(1, $this->getJson("/api/v1/party-unit-members?unit_id={$this->chair->id}&branch_id={$north->id}")->json('data'));
        $this->assertCount(0, $this->getJson("/api/v1/party-unit-members?unit_id={$this->chair->id}&branch_id={$south->id}")->json('data'));

        $box = collect($this->getJson('/api/v1/party-units')->json('data'))->firstWhere('id', $this->chair->id);
        $this->assertSame([], $box['members']);
        $this->assertSame(1, $box['branch_count']);

        // The chart for one branch lists that branch's members in its per-branch boxes.
        $forNorth = collect($this->getJson("/api/v1/party-units?branch_id={$north->id}")->json('data'))->firstWhere('id', $this->chair->id);
        $this->assertSame(['head'], array_column($forNorth['members'], 'role'));
        $forSouth = collect($this->getJson("/api/v1/party-units?branch_id={$south->id}")->json('data'))->firstWhere('id', $this->chair->id);
        $this->assertSame([], $forSouth['members']);

        // Outside a per-branch box the branch is dropped.
        $this->add(['party_unit_id' => $this->president->id, 'staff_id' => $dara->id, 'party_branch_id' => $north->id])->assertCreated()->assertJsonPath('data.branch', null);
    }

    public function test_a_person_is_only_once_a_current_member_of_a_box(): void
    {
        $dara = Staff::factory()->create();

        $first = $this->add(['party_unit_id' => $this->president->id, 'staff_id' => $dara->id])->assertCreated()->json('data');
        $this->add(['party_unit_id' => $this->president->id, 'staff_id' => $dara->id])->assertUnprocessable()->assertJsonValidationErrors('staff_id');

        // Ended: history, so the person can be added again.
        $this->putJson("/api/v1/party-unit-members/{$first['id']}", ['party_unit_id' => $this->president->id, 'staff_id' => $dara->id, 'role' => 'member', 'started_on' => '2020-01-01', 'ended_on' => '2021-12-31'])
            ->assertOk()->assertJsonPath('data.current', false);
        $this->add(['party_unit_id' => $this->president->id, 'staff_id' => $dara->id])->assertCreated();

        $box = collect($this->getJson('/api/v1/party-units')->json('data'))->firstWhere('id', $this->president->id);
        $this->assertSame(1, $box['member_count']);
    }

    public function test_a_box_with_members_cannot_be_deleted_or_change_per_branch(): void
    {
        $member = $this->add(['party_unit_id' => $this->president->id, 'staff_id' => Staff::factory()->create()->id])->json('data');

        $this->deleteJson("/api/v1/party-units/{$this->president->id}")->assertUnprocessable();
        $this->putJson("/api/v1/party-units/{$this->president->id}", ['name_km' => 'ប្រធាន', 'kind' => 'person', 'placement' => 'below', 'parent_id' => $this->committee->id])
            ->assertUnprocessable()->assertJsonValidationErrors('per_branch');
        $this->putJson("/api/v1/party-units/{$this->president->id}", ['name_km' => 'ប្រធានបក្ស', 'kind' => 'person', 'placement' => 'below', 'parent_id' => $this->president->parent_id])
            ->assertOk();

        $this->deleteJson("/api/v1/party-unit-members/{$member['id']}")->assertNoContent();
        $this->deleteJson("/api/v1/party-units/{$this->president->id}")->assertNoContent();
    }

    public function test_staff_options_include_every_active_staff_member(): void
    {
        Staff::factory()->create(['first_name' => 'Dara']);

        $this->assertContains('Dara', array_map(fn ($s) => explode(' ', $s['name'])[0], $this->getJson('/api/v1/party-unit-members/staff-options')->assertOk()->json('data')));
        $this->getJson('/api/v1/party-unit-members/branch-options')->assertOk();
    }

    public function test_view_only_cannot_change_members(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::PARTY_STRUCTURE_VIEW]);

        $this->getJson("/api/v1/party-unit-members?unit_id={$this->president->id}")->assertOk();
        $this->add(['party_unit_id' => $this->president->id, 'staff_id' => Staff::factory()->create()->id])->assertForbidden();
    }
}
