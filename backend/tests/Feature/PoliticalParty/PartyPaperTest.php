<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\Commune;
use App\Models\CommuneMember;
use App\Models\District;
use App\Models\PartyPaper;
use App\Models\PartyPaperFile;
use App\Models\Province;
use App\Models\Staff;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Candidates' papers: ticks, private files, and the papers filter. */
class PartyPaperTest extends TestCase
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

    private function row(Staff $staff, int $year = 2027): array
    {
        return ['election_year' => $year, 'commune_id' => $this->commune->id, 'staff_id' => $staff->id, 'role' => 'full'];
    }

    private function candidate(?Staff $staff = null): int
    {
        return $this->postJson('/api/v1/commune-members', $this->row($staff ?? Staff::factory()->create()))->assertCreated()->json('data.id');
    }

    private function upload(int $id, string $type = 'id_card', string ...$names)
    {
        $files = array_map(fn ($n) => UploadedFile::fake()->createWithContent($n, "%PDF-1.4\n%test"), $names ?: ['front.pdf']);

        return $this->post("/api/v1/commune-members/{$id}/papers/{$type}/files", ['files' => $files], ['Accept' => 'application/json']);
    }

    public function test_papers_are_ticked_and_files_tick_their_paper(): void
    {
        $id = $this->candidate();
        $papers = $this->getJson("/api/v1/commune-members/{$id}/papers")->assertOk()->json('data');
        $this->assertSame(['id_card', 'office', 'membership_form', 'other'], array_column($papers, 'type'));
        $this->assertSame([false, false, false, false], array_column($papers, 'received'));

        $this->putJson("/api/v1/commune-members/{$id}/papers/office", ['received' => true])->assertOk()->assertJsonPath('data.1.received', true);
        $this->putJson("/api/v1/commune-members/{$id}/papers/office", ['received' => true])->assertOk();
        $this->assertSame(1, PartyPaper::query()->count());
        $this->putJson("/api/v1/commune-members/{$id}/papers/passport", ['received' => true])->assertNotFound();

        // Both sides of the ID card; a paper with files stays ticked.
        $res = $this->upload($id, 'id_card', 'front.pdf', 'back.pdf')->assertOk()->assertJsonPath('data.0.received', true);
        $this->assertSame(['front.pdf', 'back.pdf'], array_column($res->json('data.0.files'), 'file_name'));
        $this->assertSame(['id_card', 'office'], $this->getJson('/api/v1/commune-members?election_year=2027')->json('data.0.papers'));
        $this->putJson("/api/v1/commune-members/{$id}/papers/id_card", ['received' => false])->assertJsonValidationErrors('received');

        $path = PartyPaperFile::query()->firstOrFail()->file_path;
        $this->assertStringStartsWith("tenants/{$this->tenant->id}/party-papers/", $path);
        Storage::disk('local')->assertExists($path);
        foreach ($res->json('data.0.files') as $file) {
            $this->get("/api/v1/commune-members/{$id}/paper-files/{$file['id']}")->assertOk()->assertDownload($file['file_name']);
            $this->deleteJson("/api/v1/commune-members/{$id}/paper-files/{$file['id']}")->assertOk();
        }
        Storage::disk('local')->assertMissing($path);
        $this->putJson("/api/v1/commune-members/{$id}/papers/id_card", ['received' => false])->assertOk()->assertJsonPath('data.0.received', false);
    }

    public function test_only_scans_are_taken_and_files_are_reached_only_through_their_candidate(): void
    {
        $a = $this->candidate();
        $b = $this->candidate();

        $bad = UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>');
        $this->post("/api/v1/commune-members/{$a}/papers/id_card/files", ['files' => [$bad]], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.0');
        $this->assertSame(0, PartyPaper::query()->count());

        $file = $this->upload($a)->json('data.0.files.0.id');
        $this->getJson("/api/v1/commune-members/{$b}/paper-files/{$file}")->assertNotFound();
        $this->deleteJson("/api/v1/commune-members/{$b}/paper-files/{$file}")->assertNotFound();

        $this->actingAsAdminWithPermissions([Permissions::COMMUNE_MEMBERS_VIEW]);
        $this->get("/api/v1/commune-members/{$a}/paper-files/{$file}")->assertOk();
        $this->upload($a)->assertForbidden();
        $this->putJson("/api/v1/commune-members/{$a}/papers/office", ['received' => true])->assertForbidden();
        $this->deleteJson("/api/v1/commune-members/{$a}/paper-files/{$file}")->assertForbidden();

        $this->actingAsAdminWithPermissions([Permissions::STAFF_VIEW]);
        $this->getJson("/api/v1/commune-members/{$a}/papers")->assertForbidden();
        $this->getJson("/api/v1/commune-members/{$a}/paper-files/{$file}")->assertForbidden();
    }

    public function test_the_list_filters_by_papers(): void
    {
        [$none, $some, $all] = [$this->candidate(), $this->candidate(), $this->candidate()];
        $this->putJson("/api/v1/commune-members/{$some}/papers/id_card", ['received' => true])->assertOk();
        $this->putJson("/api/v1/commune-members/{$some}/papers/other", ['received' => true])->assertOk();
        foreach (PartyPaper::REQUIRED as $type) {
            $this->putJson("/api/v1/commune-members/{$all}/papers/{$type}", ['received' => true])->assertOk();
        }
        // A paper of another year doesn't count.
        $other = CommuneMember::query()->findOrFail($none)->staff_id;
        PartyPaper::query()->create(['election_year' => 2022, 'staff_id' => $other, 'type' => 'id_card']);

        $ids = fn (string $filter) => array_column($this->getJson("/api/v1/commune-members?election_year=2027&papers={$filter}")->assertOk()->json('data'), 'id');
        $this->assertSame([$none, $some], $ids('missing'));
        $this->assertSame([$all], $ids('complete'));
        $this->assertSame([$none], $ids('no_id_card'));
        $this->assertSame([$none, $some], $ids('no_membership_form'));
        $this->getJson('/api/v1/commune-members?papers=passport')->assertJsonValidationErrors('papers');
    }

    public function test_papers_follow_the_candidate_and_go_when_they_are_removed(): void
    {
        $staff = Staff::factory()->create();
        $id = $this->candidate($staff);
        $this->upload($id)->assertOk();
        $path = PartyPaperFile::query()->firstOrFail()->file_path;

        // Another person is not given these files, and they are not lost.
        $this->putJson("/api/v1/commune-members/{$id}", $this->row(Staff::factory()->create()))->assertJsonValidationErrors('staff_id');

        // A corrected election year takes them along.
        $this->putJson("/api/v1/commune-members/{$id}", $this->row($staff, 2028))->assertOk()->assertJsonPath('data.papers', ['id_card']);
        $this->assertSame([2028], PartyPaper::query()->pluck('election_year')->all());
        Storage::disk('local')->assertExists($path);

        $this->deleteJson("/api/v1/commune-members/{$id}")->assertNoContent();
        $this->assertSame([0, 0], [PartyPaper::query()->count(), PartyPaperFile::query()->count()]);
        Storage::disk('local')->assertMissing($path);
    }
}
