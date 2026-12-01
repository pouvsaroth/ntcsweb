<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\Commune;
use App\Models\CommuneMember;
use App\Models\District;
use App\Models\PartyAgent;
use App\Models\Position;
use App\Models\Province;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Models\Village;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Candidates added as new people: kept in HRM staff under a party position, with a login only when ticked. */
class PartyPeopleTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const PARTY = [Permissions::COMMUNE_MEMBERS_VIEW, Permissions::COMMUNE_MEMBERS_CREATE, Permissions::COMMUNE_MEMBERS_UPDATE];

    private const HR = [Permissions::STAFF_VIEW, Permissions::STAFF_CREATE, Permissions::STAFF_UPDATE];

    private Commune $commune;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions([...self::PARTY, ...self::HR]);

        $district = District::factory()->create(['province_id' => Province::factory()->create()->id]);
        $this->commune = Commune::factory()->create(['district_id' => $district->id]);
    }

    /** @param  array<string, mixed>  $person */
    private function row(array $person, array $row = []): array
    {
        return [
            'election_year' => 2027,
            'commune_id' => $this->commune->id,
            'role' => 'full',
            'address' => 'អណ្តូង៣',
            'office_code' => '2230',
            'education' => 'បាក់ឌុប',
            ...$row,
            'person' => ['first_name' => 'ឆាង', 'last_name' => 'ធឿន', 'gender' => 'male', 'date_of_birth' => '1965-10-04', ...$person],
        ];
    }

    public function test_a_new_candidate_needs_no_phone_and_gets_no_login(): void
    {
        $users = User::query()->count();

        $res = $this->postJson('/api/v1/commune-members', $this->row([]))->assertCreated();
        $this->assertNull($res->json('meta.temporary_password'));
        $this->assertSame(['អណ្តូង៣', '2230', 'បាក់ឌុប'], [$res->json('data.address'), $res->json('data.office_code'), $res->json('data.education')]);
        $this->assertSame(['ឆាង ធឿន', 'candidate', false], [$res->json('data.staff.name'), $res->json('data.staff.party_role'), $res->json('data.staff.has_login')]);

        $staff = Staff::query()->findOrFail($res->json('data.staff.id'));
        $this->assertNull($staff->phone);
        $this->assertNull($staff->user_id);
        $this->assertNotEmpty($staff->employee_code);
        $this->assertSame($users, User::query()->count());

        // The second candidate uses the same position, and finds by office number.
        $this->postJson('/api/v1/commune-members', $this->row(['first_name' => 'រ៉ន'], ['office_code' => '2125']))->assertCreated();
        $this->assertSame(1, Position::query()->where('party_role', 'candidate')->count());
        $this->assertCount(1, $this->getJson('/api/v1/commune-members?election_year=2027&search=2125')->json('data'));

        // HRM > Staff opens them like anyone else, even with no login.
        $this->getJson("/api/v1/staff/{$staff->id}")->assertOk()->assertJsonPath('data.user', null);
    }

    public function test_create_login_uses_the_phone_number(): void
    {
        $this->postJson('/api/v1/commune-members', $this->row(['create_login' => true]))->assertJsonValidationErrors('person.phone');
        $this->assertSame(0, Staff::query()->count());

        $res = $this->postJson('/api/v1/commune-members', $this->row(['create_login' => true, 'phone' => '015 111 222']))->assertCreated();
        $this->assertSame('015111222', $res->json('meta.temporary_password'));
        $user = Staff::query()->findOrFail($res->json('data.staff.id'))->user;
        $this->assertSame('015111222', $user->phone);

        // Their role opens nothing until the school gives it permissions.
        $role = Role::query()->where('tenant_id', $this->tenant->id)->where('slug', 'party-member')->firstOrFail();
        $this->assertTrue($user->roles->contains($role->id));
        $this->assertCount(0, $role->permissions);

        // One phone = one account; without a login the number may repeat.
        $this->postJson('/api/v1/commune-members', $this->row(['create_login' => true, 'phone' => '015111222']))->assertJsonValidationErrors('person.phone');
        $this->postJson('/api/v1/commune-members', $this->row(['phone' => '015111222']))->assertCreated();
    }

    public function test_a_login_can_be_created_later_and_needs_the_staff_permission(): void
    {
        $id = $this->postJson('/api/v1/commune-members', $this->row([]))->json('data.id');
        $member = CommuneMember::query()->findOrFail($id);
        $edit = $this->row(['last_name' => 'ថ្មី', 'phone' => '015333444', 'create_login' => true], ['staff_id' => $member->staff_id]);

        $this->actingAsAdminWithPermissions(self::PARTY);
        $this->putJson("/api/v1/commune-members/{$id}", $edit)->assertForbidden();
        $this->postJson('/api/v1/commune-members', $this->row(['phone' => '015333444', 'create_login' => true]))->assertForbidden();
        $this->assertNull($member->staff->fresh()->user_id);

        $this->actingAsAdminWithPermissions([...self::PARTY, ...self::HR]);
        $res = $this->putJson("/api/v1/commune-members/{$id}", $edit)->assertOk();
        $this->assertSame(['015333444', 'ឆាង ថ្មី', true], [$res->json('meta.temporary_password'), $res->json('data.staff.name'), $res->json('data.staff.has_login')]);

        // Already has one: ticking again changes nothing, and the phone must stay.
        $again = $this->putJson("/api/v1/commune-members/{$id}", $edit)->assertOk();
        $this->assertNull($again->json('meta.temporary_password'));
        $this->putJson("/api/v1/commune-members/{$id}", $this->row([], ['staff_id' => $member->staff_id]))->assertJsonValidationErrors('person.phone');
    }

    public function test_an_employee_can_be_a_candidate_but_is_only_changed_in_staff(): void
    {
        $employee = Staff::factory()->create(['first_name' => 'Dara']);
        $row = ['election_year' => 2027, 'commune_id' => $this->commune->id, 'role' => 'full', 'staff_id' => $employee->id];
        $id = $this->postJson('/api/v1/commune-members', $row)->assertCreated()->json('data.id');

        $this->putJson("/api/v1/commune-members/{$id}", $this->row(['first_name' => 'Changed'], ['staff_id' => $employee->id]))->assertJsonValidationErrors('person');
        $this->assertSame('Dara', $employee->fresh()->first_name);

        // Neither can a party person's row be used to reach an employee's record.
        $party = $this->postJson('/api/v1/commune-members', $this->row([]))->json('data.id');
        $this->putJson("/api/v1/commune-members/{$party}", $this->row(['first_name' => 'Changed'], ['staff_id' => $employee->id]))->assertJsonValidationErrors('person');

        // The employee stays in the employee lists; the party person is left out, but still in HRM > Staff.
        $this->assertSame([$employee->id], Staff::query()->employees()->pluck('id')->all());
        $this->assertCount(2, $this->getJson('/api/v1/staff')->json('data'));
        $this->assertSame([$employee->id], array_column($this->getJson('/api/v1/staff?employees_only=1')->json('data'), 'id'));
    }

    public function test_an_employee_position_called_candidate_is_not_taken_over(): void
    {
        $own = Position::factory()->create(['name' => 'Candidate']);

        $this->postJson('/api/v1/commune-members', $this->row([]))->assertCreated();

        $this->assertNull($own->fresh()->party_role);
        $this->assertSame('Candidate (Party)', Position::query()->where('party_role', 'candidate')->value('name'));
    }

    public function test_add_staff_makes_a_login_only_when_ticked(): void
    {
        $position = Position::factory()->create(['role_id' => Role::factory()->create(['tenant_id' => $this->tenant->id])->id]);
        $staff = ['first_name' => 'Sok', 'last_name' => 'Dara', 'position_id' => $position->id];

        // As before unless it is turned off.
        $this->postJson('/api/v1/staff', $staff)->assertJsonValidationErrors('phone');
        $this->postJson('/api/v1/staff', [...$staff, 'create_login' => true])->assertJsonValidationErrors('phone');

        $res = $this->postJson('/api/v1/staff', [...$staff, 'create_login' => false])->assertCreated();
        $this->assertNull($res->json('data.user'));
        $this->assertNull($res->json('meta.temporary_password'));
        $id = $res->json('data.id');

        $this->putJson("/api/v1/staff/{$id}", ['first_name' => 'Sokha', 'phone' => ''])->assertOk();
        $this->putJson("/api/v1/staff/{$id}", ['create_login' => true])->assertJsonValidationErrors('phone');
        $res = $this->putJson("/api/v1/staff/{$id}", ['create_login' => true, 'phone' => '015777888'])->assertOk();
        $this->assertSame(['015777888', '015777888'], [$res->json('meta.temporary_password'), $res->json('data.user.phone')]);
        $this->assertTrue(Staff::query()->findOrFail($id)->user->roles->contains($position->role_id));

        // Someone with a login keeps needing a phone.
        $this->putJson("/api/v1/staff/{$id}", ['phone' => ''])->assertJsonValidationErrors('phone');
    }

    public function test_both_lists_keep_a_village_of_the_commune_and_the_member_date(): void
    {
        // 06:30 on 2 December in Cambodia is still 1 December on the server.
        $this->travelTo('2026-12-01 23:30:00');
        $village = Village::factory()->create(['commune_id' => $this->commune->id, 'name_km' => 'កណ្ដាល']);
        $elsewhere = Village::factory()->create();

        foreach (['commune-members', 'party-agents'] as $list) {
            $url = "/api/v1/{$list}";
            $row = $this->row([], ['village_id' => $village->id, 'joined_on' => '2026-12-02']);
            $this->postJson($url, [...$row, 'village_id' => $elsewhere->id])->assertJsonValidationErrors('village_id');
            $this->postJson($url, [...$row, 'joined_on' => '2026-12-03'])->assertJsonValidationErrors('joined_on');
            // Nobody is left in Staff when the row is refused.
            $this->assertSame(0, Staff::query()->whereHas('position', fn ($q) => $q->where('party_role', $list === 'party-agents' ? 'agent' : 'candidate'))->count());

            $saved = $this->postJson($url, $row)->assertCreated()
                ->assertJsonPath('data.village_id', $village->id)->assertJsonPath('data.address', 'កណ្ដាល')->assertJsonPath('data.joined_on', '2026-12-02')->json('data');

            // Without a village the address sent is kept; one that names a village (however typed) is shown as that village.
            $change = fn (array $more) => $this->putJson("{$url}/{$saved['id']}", [
                'election_year' => 2027, 'commune_id' => $this->commune->id, 'role' => 'full', 'staff_id' => $saved['staff']['id'], 'village_id' => null, ...$more,
            ])->assertOk();
            $change(['address' => 'អណ្តូង៣'])->assertJsonPath('data.village_id', null)->assertJsonPath('data.address', 'អណ្តូង៣')->assertJsonPath('data.joined_on', null);
            $change(['address' => 'ភូមិ កណ្តាល'])->assertJsonPath('data.village_id', $village->id);
            $change(['address' => null])->assertJsonPath('data.village_id', null)->assertJsonPath('data.address', null);
        }
    }

    public function test_both_lists_find_a_name_however_it_is_typed(): void
    {
        $place = ['election_year' => 2027, 'province_id' => $this->commune->district->province_id, 'district_id' => $this->commune->district_id, 'commune_id' => $this->commune->id];
        // The second person's name has an invisible space (U+200B), as pasted Khmer text can.
        $people = collect([['សុខ', 'ដារ៉ា'], ["ចាន់\u{200B}", 'ធីតា'], ['កែវ', 'សុភា']])
            ->map(fn (array $name) => Staff::factory()->create(['first_name' => $name[0], 'last_name' => $name[1], 'other_name' => null]));
        foreach ($people as $i => $person) {
            CommuneMember::query()->create([...$place, 'role' => 'full', 'position' => $i + 1, 'staff_id' => $person->id]);
            PartyAgent::query()->create([...$place, 'staff_id' => $person->id]);
        }

        foreach (['commune-members', 'party-agents'] as $list) {
            $found = fn (string $search) => array_column(array_column($this->getJson("/api/v1/{$list}?election_year=2027&search=".urlencode($search))->assertOk()->json('data'), 'staff'), 'id');
            foreach (['សុខ ដារ៉ា', 'សុខដារ៉ា', 'ដារ៉ា សុខ', 'ដារ៉ាសុខ', 'សុខ  ដារ៉ា', "សុខ\u{200B}ដារ៉ា", "សុខ\u{00A0}ដារ៉ា", 'ដារ៉ា'] as $typed) {
                $this->assertSame([$people[0]->id], $found($typed), "{$list}: {$typed}");
            }
            $this->assertSame([$people[1]->id], $found('ចាន់ធីតា'));
            // Wildcards are plain characters; only invisible spaces is an empty search (TrimStrings).
            $this->assertSame([], $found('សុខ%ដារ៉ា'));
            $this->assertCount(3, $found("\u{200B}\u{200B}\u{200B}"));
        }
    }
}
