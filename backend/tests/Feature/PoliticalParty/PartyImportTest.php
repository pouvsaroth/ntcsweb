<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\Commune;
use App\Models\CommuneMember;
use App\Models\CommuneSeat;
use App\Models\District;
use App\Models\PartyAgent;
use App\Models\PartyPaper;
use App\Models\Province;
use App\Models\Staff;
use App\Models\Village;
use App\Services\Party\PartyDocuments;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Candidates & Agents import: the official workbook and the template, previewed, with new people saved to Staff. */
class PartyImportTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const MEMBERS = [Permissions::COMMUNE_MEMBERS_VIEW, Permissions::COMMUNE_MEMBERS_CREATE, Permissions::COMMUNE_MEMBERS_UPDATE];

    private const SEATS = [Permissions::ELECTION_OFFICES_CREATE, Permissions::ELECTION_OFFICES_UPDATE];

    private const CANDIDATE_HEAD = ['ល.រ', 'គោត្តនាម-នាម', 'ភេទ', 'ថ្ងៃ-ខែ-ឆ្នាំកំណើត', 'អាសយដ្ឋាន', 'លេខការិ.បោះឆ្នោត', 'លេខទូរសព្ទ', 'កម្រិតវប្បធម៌', 'សម្គាល់', 'អត្តសញ្ញាណបណ្ណ', 'ការិយាល័យ', 'ពាក្យចូលសមាជិក', 'សភាព'];

    private const AGENT_HEAD = ['ល.រ', 'គោត្តនាម-នាម', 'ភេទ', 'ថ្ងៃ-ខែ-ឆ្នាំកំណើត', 'អាសយដ្ឋានបច្ចុប្បន្ន', 'លេខកូដការិ.', 'លេខទូរសព្ទ', 'សម្គាល់', 'អត្តសញ្ញាណបណ្ណ', 'ការិយាល័យ', 'ពាក្យចូលសមាជិក'];

    private Commune $a;

    private Commune $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions([...self::MEMBERS, ...self::SEATS]);
        $province = Province::factory()->create(['name_km' => 'រាជធានីភ្នំពេញ', 'name_latin' => 'Phnom Penh']);
        $district = District::factory()->create(['province_id' => $province->id, 'name_km' => 'ខណ្ឌព្រែកព្នៅ', 'name_latin' => 'Praek Pnov']);
        $this->a = Commune::factory()->create(['district_id' => $district->id, 'name_km' => 'សង្កាត់ពញាពន់', 'name_latin' => 'Ponhea Pon']);
        // A name with a space, and no kind of place, as rural communes are stored.
        $this->b = Commune::factory()->create(['district_id' => $district->id, 'name_km' => 'សំរោង ថ្មី', 'name_latin' => 'Samraong']);
    }

    /** @param  array<string, list<list<mixed>>>  $sheets */
    private function workbook(array $sheets): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'imp');
        $writer = new Writer;
        $writer->openToFile($path);
        foreach (array_keys($sheets) as $i => $name) {
            ($i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent())->setName($name);
            foreach ($sheets[$name] as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();

        return $path;
    }

    private function send(string $url, string $path, array $more = [])
    {
        return $this->post("/api/v1/commune-members/{$url}", [
            'election_year' => 2027,
            'file' => new UploadedFile($path, 'people.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ...$more,
        ], ['Accept' => 'application/json']);
    }

    /** @return array<string, array<string, mixed>> the preview's rows by "list name" */
    private function rows(array $preview): array
    {
        return collect($preview['rows'])->keyBy(fn ($r) => "{$r['list']} {$r['name']}")->all();
    }

    /** Save a preview with its suggestions, and `$choices` (by "list name") on top. */
    private function save(string $path, array $preview, array $choices = [], bool $seats = false): array
    {
        $all = collect($preview['rows'])->mapWithKeys(fn ($r) => [$r['key'] => $choices["{$r['list']} {$r['name']}"] ?? $r['choice']])->filter();

        return $this->send('import', $path, ['token' => $preview['token'], 'choices' => $all->toJson(), 'save_seats' => $seats ? '1' : '0'])->assertOk()->json('data');
    }

    /** The party's own layout: summary, candidates, an empty list and agents. */
    private function official(): string
    {
        $top = fn (string $title, string $place) => [['គណបក្ស'], ['ពាក្យស្លោក'], [], ['គណៈកម្មាធិការប្រតិបត្តិខណ្ឌព្រែកព្នៅ'], ['លេខ៖...'], [$title], [$place]];

        return $this->workbook([
            'របាយការណ៌សរុប' => [
                ['គណបក្ស'], [],
                ['ល.រ', 'ឈ្មោះសង្កាត់', "ចំនួនសមាជិក\nក្រុមប្រឹក្សា", 'បេក្ខជនពេញសិទ្ធ', null],
                [null, null, null, 'សរុប', 'ស្រី'],
                [1, 'សង្កាត់ពញាពន់', 7, 2, 1], [2, 'សង្កាត់សំរោងថ្មី', 5, 0, 0], [3, 'សង្កាត់គ្មាន', 3, 0, 0], [4, null, null],
                [null, 'សរុប', 15, 2, 1], [null, 'សង្កាត់ពញាពន់', 99],
            ],
            'ពញាពន់' => [
                ...$top('បញ្ជីបេក្ខជន', 'គណៈកម្មាធិការប្រតិបត្តិសង្កាត់ពញាពន់ ខណ្ឌព្រែកព្នៅ រាជធានីភ្នំពេញ'),
                self::CANDIDATE_HEAD,
                [1, "សុខ\u{200B} ដារ៉ា", 'ប្រុស', '១៨ កញ្ញា ១៩៨៨', 'ធំត្បូង', '0155', '០១៥២៣៧៤២២', 'បរិញ្ញាបត្រ', null, 'យ', null, 'y', 'ពេញសិទ្ធ'],
                [2, 'ចាន់ បុប្ផា', 'ស្រី', '02-09-1993', null, 2155, 12345678, null, null, null, null, null, 'ពេញសិទ្ធិ'],
                [3, 'ពៅ វាសនា', 'ប្រុស', '២២ ធ្នូ ១៩៨៤', 'ធំត្បូង', null, null, null, null, null, null, null, 'បម្រុង'],
                [4, null, null],
                [null, 'សរុប', 3], [null, 'ស្រី', 1], ['ប្រធាន', 'ហត្ថលេខា មួយ', 'ប្រុស'],
            ],
            'ភ្នាក់ងារពញាពន់' => [
                ...$top('តារាងបញ្ជីឈ្មោះភ្នាក់ងារ', 'សង្កាត់ពញាពន់ ខណ្ឌព្រែកព្នៅ រាជធានីភ្នំពេញ'),
                self::AGENT_HEAD,
                [1, 'ពៅ វាសនា', 'ប្រុស', null, 'ធំត្បូង', '2156', null, 'ភ្នាក់ងារ', null, null, null],
                [null, 'សរុប', 1],
            ],
            'ភ្នាក់ងារសំរោង' => [
                ...$top('តារាងបញ្ជីឈ្មោះភ្នាក់ងារ', 'សំរោង ថ្មី ខណ្ឌព្រែកព្នៅ រាជធានីភ្នំពេញ'),
                self::AGENT_HEAD,
                [1, 'លី ម៉ារី', 'ស្រី', null, null, null, null, null, 'យ', null, null],
            ],
        ]);
    }

    public function test_the_official_workbook_is_previewed_then_saves_new_people_to_staff(): void
    {
        $path = $this->official();
        $preview = $this->send('import/preview', $path)->assertOk()->json('data');
        $this->assertSame([], $preview['problems']);
        $this->assertTrue($preview['can_save_seats']);
        $this->assertSame([[7, null], [5, null]], array_map(fn ($s) => [$s['seats'], $s['current']], $preview['seats']));
        $this->assertSame(['សង្កាត់គ្មាន'], $preview['unknown_seats']);
        $rows = $this->rows($preview);
        $this->assertCount(5, $preview['rows']);
        $this->assertSame(['new', '1988-09-18', '015237422', ['id_card', 'membership_form'], 9], array_map(fn ($k) => $rows['candidate សុខ ដារ៉ា'][$k], ['choice', 'date_of_birth', 'phone', 'papers', 'row']));
        // Same name, gender, commune and address: the agent is that candidate.
        $this->assertSame('row:'.$rows['candidate ពៅ វាសនា']['key'], $rows['agent ពៅ វាសនា']['choice']);
        $this->assertSame('Samraong', $rows['agent លី ម៉ារី']['commune']['name_latin']);

        // A preview saves nothing.
        $this->assertSame([0, 0, 0], [Staff::query()->count(), CommuneMember::query()->count(), CommuneSeat::query()->count()]);

        $saved = $this->save($path, $preview, seats: true);
        $this->assertSame([3, 2, 4, 2, []], [$saved['added'], $saved['agents'], $saved['new_staff'], $saved['seats'], $saved['problems']]);
        $dara = Staff::query()->with('position')->where('first_name', 'សុខ')->firstOrFail();
        $this->assertSame(['ដារ៉ា', '015237422', 'candidate', null], [$dara->last_name, $dara->phone, $dara->position->party_role, $dara->user_id]);
        $member = CommuneMember::query()->where('staff_id', $dara->id)->firstOrFail();
        $this->assertSame([$this->a->id, 'full', 1, 'ធំត្បូង', '0155', 'បរិញ្ញាបត្រ'], [$member->commune_id, $member->role, $member->position, $member->address, $member->office_code, $member->education]);
        $this->assertSame('012345678', Staff::query()->where('first_name', 'ចាន់')->value('phone'));
        $both = Staff::query()->where('first_name', 'ពៅ')->sole();
        $this->assertTrue(PartyAgent::query()->where('staff_id', $both->id)->where('office_code', '2156')->exists());
        $this->assertSame('agent', Staff::query()->with('position')->where('first_name', 'លី')->sole()->position->party_role);
        $this->assertSame(3, PartyPaper::query()->count());

        // The same file again changes nobody and adds nobody.
        CommuneMember::query()->where('staff_id', $both->id)->update(['address' => 'ធំត្បូង', 'education' => 'kept']);
        $again = $this->send('import/preview', $path)->json('data');
        $this->assertNotContains('new', array_column($again['rows'], 'choice'));
        $this->assertNotContains(null, array_column($again['rows'], 'choice'));
        $saved = $this->save($path, $again);
        $this->assertSame([0, 0, 0, 5, 0], [$saved['added'], $saved['agents'], $saved['new_staff'], $saved['updated'], $saved['moved']]);
        $this->assertSame([4, 3, 2, 3], [Staff::query()->count(), CommuneMember::query()->count(), PartyAgent::query()->count(), PartyPaper::query()->count()]);
        $this->assertSame('kept', CommuneMember::query()->where('staff_id', $both->id)->value('education'));
    }

    public function test_an_imported_address_picks_its_village_and_a_move_leaves_the_old_one(): void
    {
        $village = Village::factory()->create(['commune_id' => $this->a->id, 'name_km' => 'ធំត្បូង']);
        $path = $this->official();
        $this->save($path, $this->send('import/preview', $path)->assertOk()->json('data'));
        $this->assertSame([$village->id, $village->id], CommuneMember::query()->whereNotNull('village_id')->pluck('village_id')->all());
        $this->assertSame([$village->id], PartyAgent::query()->whereNotNull('village_id')->pluck('village_id')->all());

        // The same candidate, in the other commune and with no address.
        $member = CommuneMember::query()->whereNotNull('village_id')->with('staff')->firstOrFail();
        $move = $this->workbook(['Candidates' => [
            ['Province', 'District', 'Commune', 'Type', 'No.', 'Employee code'],
            ['Phnom Penh', 'Praek Pnov', 'Samraong', 'Full', 1, $member->staff->employee_code],
        ]]);
        $this->save($move, $this->send('import/preview', $move)->assertOk()->json('data'));
        $this->assertSame([$this->b->id, null], [$member->refresh()->commune_id, $member->village_id]);
    }

    public function test_people_already_in_staff_are_linked_or_must_be_chosen_and_never_changed(): void
    {
        $same = Staff::factory()->create(['first_name' => 'សុខ', 'last_name' => 'ដារ៉ា', 'gender' => 'male', 'date_of_birth' => '1988-09-18', 'phone' => '+855 15 237 422', 'national_id' => 'KEEP']);
        $otherBirth = Staff::factory()->create(['first_name' => 'ចាន់', 'last_name' => 'បុប្ផា', 'gender' => 'female', 'date_of_birth' => '2008-09-10', 'phone' => null]);
        Staff::factory()->create(['first_name' => 'ចាន់', 'last_name' => 'បុប្ផា', 'gender' => 'male']);
        $path = $this->official();

        $preview = $this->send('import/preview', $path)->json('data');
        $rows = $this->rows($preview);
        $this->assertSame("staff:{$same->id}", $rows['candidate សុខ ដារ៉ា']['choice']);
        $this->assertNull($rows['candidate ចាន់ បុប្ផា']['choice']);
        $this->assertSame(["staff:{$otherBirth->id}"], array_column($rows['candidate ចាន់ បុប្ផា']['options'], 'value'));

        // Nothing is saved until it is chosen, and only one of its options can be.
        foreach ([[], ['candidate ចាន់ បុប្ផា' => "staff:{$same->id}"]] as $choices) {
            $refused = $this->save($path, $preview, $choices);
            $this->assertSame([10], array_column($refused['problems'], 'row'));
            $this->assertSame([3, 0], [Staff::query()->count(), CommuneMember::query()->count()]);
        }

        $saved = $this->save($path, $preview, ['candidate ចាន់ បុប្ផា' => "staff:{$otherBirth->id}"]);
        $this->assertSame([3, 2], [$saved['added'], $saved['new_staff']]);
        $this->assertSame(0, CommuneSeat::query()->count());
        $this->assertSame('2008-09-10', $otherBirth->refresh()->date_of_birth->toDateString());
        $this->assertSame(['KEEP', '+855 15 237 422'], [$same->refresh()->national_id, $same->phone]);
    }

    public function test_an_old_preview_cannot_be_saved_and_seats_need_their_permission(): void
    {
        $path = $this->official();
        $preview = $this->send('import/preview', $path)->json('data');
        $this->save($path, $preview);
        $this->assertCount(1, $this->save($path, $preview)['problems']); // a second click
        $this->assertSame(4, Staff::query()->count());

        $this->actingAsAdminWithPermissions(self::MEMBERS);
        $preview = $this->send('import/preview', $path)->assertOk()->assertJsonPath('data.can_save_seats', false)->json('data');
        $this->send('import', $path, ['token' => $preview['token'], 'choices' => '{}', 'save_seats' => '1'])->assertForbidden();
        $this->send('import', $path)->assertJsonValidationErrors('token');
    }

    public function test_the_template_takes_new_people_and_agents_and_lists_every_problem(): void
    {
        $head = ['Province', 'District', 'Commune', 'Type', 'No.', 'Employee code', 'First name', 'Last name', 'Gender', 'Birth date', 'Phone'];
        $place = ['Phnom Penh', 'Praek Pnov', 'Ponhea Pon'];
        $bad = $this->workbook(['People' => [
            $head,
            [...$place, 'Full', null, null, 'Only'],
            [],
            [...$place, 'Full', null, null, 'A', 'B', 'Nope'],
            [...$place, 'Full', null, null, 'A', 'C', 'Male', '31-02-1990'],
            ['Phnom Penh', 'Praek Pnov', 'Nowhere', 'Full', null, null, 'A', 'D'],
            [...$place, 'Boss', null, null, 'A', 'E'],
        ]]);
        $this->assertSame([2, 4, 5, 6, 7], array_column($this->send('import/preview', $bad)->json('data.problems'), 'row'));

        $good = $this->workbook(['People' => [
            $head,
            [...$place, 'Full', 2, null, 'Second', 'Person', 'Male', '31-12-1980', '012 345 678'],
            [...$place, 'Full', 1, null, 'First', 'Person', 'F'],
            [...$place, 'Agent', null, null, 'An', 'Agent'],
        ]]);
        $preview = $this->send('import/preview', $good)->json('data');
        $this->assertSame([1, 2, 3], [$this->save($good, $preview)['agents'], CommuneMember::query()->count(), Staff::query()->count()]);
        $this->assertSame(['First', 'Second'], CommuneMember::query()->with('staff')->orderBy('position')->get()->map(fn ($m) => $m->staff->first_name)->all());

        // Two new people with one name on one list are pointed out.
        $twice = $this->workbook(['People' => [$head, [...$place, 'Full', null, null, 'Same', 'Name'], [...$place, 'Reserve', null, null, 'Same', 'Name']]]);
        $this->assertSame([null, ['sheet' => 'People', 'row' => 2]], array_column($this->send('import/preview', $twice)->json('data.rows'), 'repeats'));
    }

    public function test_a_file_downloaded_from_the_summary_can_be_imported_again(): void
    {
        $path = $this->official();
        $this->save($path, $this->send('import/preview', $path)->json('data'), seats: true);

        $documents = app(PartyDocuments::class);
        $file = (string) tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($file, $documents->excel($documents->sheets(2027, ['province_id' => $this->a->district->province_id, 'district_id' => $this->a->district_id, 'commune_id' => null], 'all', true)));

        $preview = $this->send('import/preview', $file)->assertOk()->json('data');
        $this->assertSame([[], []], [$preview['problems'], $preview['unknown_seats']]);
        $this->assertSame([[7, 7], [5, 5]], array_map(fn ($s) => [$s['seats'], $s['current']], $preview['seats']));
        $saved = $this->save($file, $preview);
        $this->assertSame([5, 0, 0, 0], [$saved['updated'], $saved['added'], $saved['agents'], $saved['new_staff']]);
        $this->assertSame(4, Staff::query()->count());
    }
}
