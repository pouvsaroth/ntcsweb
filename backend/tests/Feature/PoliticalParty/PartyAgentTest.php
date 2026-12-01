<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\Commune;
use App\Models\District;
use App\Models\PartyAgent;
use App\Models\PartyPaper;
use App\Models\PartyPaperFile;
use App\Models\Position;
use App\Models\Province;
use App\Models\Staff;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Polling and counting agents by commune and office; papers are shared with the Candidates list. */
class PartyAgentTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private Commune $commune;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAsAdminWithPermissions([
            Permissions::COMMUNE_MEMBERS_VIEW, Permissions::COMMUNE_MEMBERS_CREATE,
            Permissions::COMMUNE_MEMBERS_UPDATE, Permissions::COMMUNE_MEMBERS_DELETE,
        ]);
        $district = District::factory()->create(['province_id' => Province::factory()->create()->id]);
        $this->commune = Commune::factory()->create(['district_id' => $district->id]);
    }

    private function row(?Staff $staff, array $more = []): array
    {
        return ['election_year' => 2027, 'commune_id' => $this->commune->id, ...($staff ? ['staff_id' => $staff->id] : []), ...$more];
    }

    private function agent(?Staff $staff = null, array $more = []): int
    {
        return $this->postJson('/api/v1/party-agents', $this->row($staff ?? Staff::factory()->create(), $more))->assertCreated()->json('data.id');
    }

    private function candidate(Staff $staff): int
    {
        return $this->postJson('/api/v1/commune-members', $this->row($staff, ['role' => 'reserve']))->assertCreated()->json('data.id');
    }

    private function upload(string $row): void
    {
        $file = UploadedFile::fake()->createWithContent('card.pdf', "%PDF-1.4\n%test");
        $this->post("/api/v1/{$row}/papers/id_card/files", ['files' => [$file]], ['Accept' => 'application/json'])->assertOk();
    }

    public function test_a_new_agent_is_kept_in_staff_and_can_be_changed(): void
    {
        $person = ['first_name' => 'ពៅ', 'last_name' => 'វាសនា', 'gender' => 'female'];
        $res = $this->postJson('/api/v1/party-agents', $this->row(null, ['office_code' => '2125', 'address' => 'ភូមិ១', 'person' => $person]))->assertCreated()
            ->assertJsonPath('data.staff.party_role', 'agent')->assertJsonPath('data.staff.has_login', false)
            ->assertJsonPath('data.office_code', '2125')->assertJsonPath('data.commune.id', $this->commune->id)
            ->assertJsonPath('data.papers', []);
        [$id, $staffId] = [$res->json('data.id'), $res->json('data.staff.id')];
        $this->assertSame(1, Position::query()->where('party_role', Position::PARTY_AGENT)->count());
        $this->assertSame(0, Staff::query()->employees()->whereKey($staffId)->count());

        $this->putJson("/api/v1/party-agents/{$id}", [...$this->row(null, ['staff_id' => $staffId, 'office_code' => '2126']), 'person' => [...$person, 'phone' => '012 000 111']])
            ->assertOk()->assertJsonPath('data.office_code', '2126')->assertJsonPath('data.staff.phone', '012 000 111');

        // A login is a staff account: it needs the staff permission too.
        $this->postJson('/api/v1/party-agents', $this->row(null, ['person' => [...$person, 'phone' => '012 000 222', 'create_login' => true]]))->assertForbidden();
        $this->assertSame(1, PartyAgent::query()->count());
    }

    public function test_the_list_is_in_office_order_with_counts_and_filters(): void
    {
        $woman = Staff::factory()->create(['gender' => 'female']);
        $none = $this->agent(Staff::factory()->create(['gender' => 'male']));
        $late = $this->agent($woman, ['office_code' => '2125']);
        $early = $this->agent(Staff::factory()->create(['gender' => 'male']), ['office_code' => '999']);
        $same = $this->agent(Staff::factory()->create(['gender' => 'male']), ['office_code' => '2125']);

        $res = $this->getJson("/api/v1/party-agents?election_year=2027&commune_id={$this->commune->id}")->assertOk();
        $this->assertSame([$early, $late, $same, $none], array_column($res->json('data'), 'id'));
        $this->assertSame([4, 1, 2, 1], [$res->json('meta.summary.total'), $res->json('meta.summary.women'), $res->json('meta.summary.offices'), $res->json('meta.summary.communes')]);
        $this->assertSame([2027], $this->getJson('/api/v1/commune-members/years')->json('data'));

        $this->assertSame([$early], array_column($this->getJson('/api/v1/party-agents?search=999')->json('data'), 'id'));
        $this->putJson("/api/v1/party-agents/{$late}/papers/id_card", ['received' => true])->assertOk();
        $this->assertSame([$early, $same, $none], array_column($this->getJson('/api/v1/party-agents?papers=no_id_card')->json('data'), 'id'));
        $this->assertSame([], $this->getJson('/api/v1/party-agents?election_year=2022')->json('data'));
    }

    public function test_once_per_year_but_a_candidate_can_be_an_agent_too(): void
    {
        $staff = Staff::factory()->create();
        $id = $this->agent($staff);
        $this->postJson('/api/v1/party-agents', $this->row($staff))->assertJsonValidationErrors('staff_id');
        $this->candidate($staff);

        $option = collect($this->getJson('/api/v1/party-agents/staff-options?election_year=2027')->assertOk()->json('data'))->firstWhere('id', $staff->id);
        $this->assertSame([$id, null], [$option['taken']['member_id'], $option['taken']['role']]);
        $this->postJson('/api/v1/party-agents', $this->row(Staff::factory()->create(), ['commune_id' => 999999]))->assertJsonValidationErrors('commune_id');
    }

    public function test_shared_papers_stay_until_the_person_is_on_neither_list(): void
    {
        $staff = Staff::factory()->create();
        $agent = $this->agent($staff);
        $candidate = $this->candidate($staff);
        $this->upload("party-agents/{$agent}");
        $path = PartyPaperFile::query()->firstOrFail()->file_path;
        $this->getJson("/api/v1/commune-members/{$candidate}/papers")->assertOk()->assertJsonPath('data.0.files.0.file_name', 'card.pdf');

        // Moving the agent row to another year or person leaves the candidate's papers alone.
        $this->putJson("/api/v1/party-agents/{$agent}", $this->row($staff, ['election_year' => 2032]))->assertOk()->assertJsonPath('data.papers', []);
        $this->assertSame([2027], PartyPaper::query()->pluck('election_year')->all());
        $this->putJson("/api/v1/party-agents/{$agent}", $this->row($staff))->assertOk()->assertJsonPath('data.papers', ['id_card']);
        $other = Staff::factory()->create();
        $this->putJson("/api/v1/party-agents/{$agent}", $this->row($other))->assertOk()->assertJsonPath('data.papers', []);
        $this->putJson("/api/v1/party-agents/{$agent}", $this->row($staff))->assertOk();

        $this->deleteJson("/api/v1/commune-members/{$candidate}")->assertNoContent();
        Storage::disk('local')->assertExists($path);
        $this->getJson("/api/v1/party-agents/{$agent}/papers")->assertOk()->assertJsonPath('data.0.received', true);

        // Now only an agent: another person is refused while files exist, and nothing changes.
        $this->putJson("/api/v1/party-agents/{$agent}", $this->row($other))->assertJsonValidationErrors('staff_id');
        $this->assertSame($staff->id, PartyAgent::query()->findOrFail($agent)->staff_id);

        $this->deleteJson("/api/v1/party-agents/{$agent}")->assertNoContent();
        $this->assertSame([0, 0], [PartyPaper::query()->count(), PartyPaperFile::query()->count()]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        $id = $this->agent();
        $this->upload("party-agents/{$id}");
        $file = PartyPaperFile::query()->firstOrFail()->id;

        $this->actingAsAdminWithPermissions([Permissions::COMMUNE_MEMBERS_VIEW]);
        $this->getJson('/api/v1/party-agents')->assertOk();
        $this->get("/api/v1/party-agents/{$id}/paper-files/{$file}")->assertOk();
        $this->getJson('/api/v1/party-agents/staff-options')->assertForbidden();
        $this->postJson('/api/v1/party-agents', $this->row(Staff::factory()->create()))->assertForbidden();
        $this->putJson("/api/v1/party-agents/{$id}", $this->row(Staff::factory()->create()))->assertForbidden();
        $this->putJson("/api/v1/party-agents/{$id}/papers/office", ['received' => true])->assertForbidden();
        $this->deleteJson("/api/v1/party-agents/{$id}/paper-files/{$file}")->assertForbidden();
        $this->deleteJson("/api/v1/party-agents/{$id}")->assertForbidden();

        $this->actingAsAdminWithPermissions([Permissions::STAFF_VIEW]);
        $this->getJson('/api/v1/party-agents')->assertForbidden();
        $this->getJson("/api/v1/party-agents/{$id}/papers")->assertForbidden();
        $this->getJson("/api/v1/party-agents/{$id}/paper-files/{$file}")->assertForbidden();
    }
}
