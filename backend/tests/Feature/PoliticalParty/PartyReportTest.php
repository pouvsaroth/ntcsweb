<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\Commune;
use App\Models\CommuneMember;
use App\Models\CommuneSeat;
use App\Models\District;
use App\Models\PartyAgent;
use App\Models\PartyPaper;
use App\Models\PartyReportSetting;
use App\Models\Province;
use App\Models\Staff;
use App\Services\Party\PartyDocuments;
use App\Support\Authorization\Permissions;
use App\Support\Excel\XlsxLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;
use ZipArchive;

/** Candidates & Agents, Summary: counts per place, and the official documents. */
class PartyReportTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private District $district;

    private Commune $a;

    private Commune $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions([Permissions::COMMUNE_MEMBERS_VIEW, Permissions::COMMUNE_MEMBERS_UPDATE]);
        $province = Province::factory()->create(['name_km' => 'រាជធានីភ្នំពេញ']);
        $this->district = District::factory()->create(['province_id' => $province->id, 'name_km' => 'ខណ្ឌព្រែកព្នៅ']);
        $this->a = Commune::factory()->create(['district_id' => $this->district->id, 'name_km' => 'សង្កាត់ពញាពន់']);
        $this->b = Commune::factory()->create(['district_id' => $this->district->id, 'name_km' => 'សង្កាត់សំរោង']);
    }

    private function at(Commune $commune): array
    {
        return ['election_year' => 2027, 'province_id' => $this->district->province_id, 'district_id' => $this->district->id, 'commune_id' => $commune->id];
    }

    private function candidate(Commune $commune, string $role, int $position, array $staff = [], array $row = []): CommuneMember
    {
        return CommuneMember::query()->create([...$this->at($commune), 'role' => $role, 'position' => $position, 'staff_id' => Staff::factory()->create($staff)->id, ...$row]);
    }

    private function place(?Commune $commune = null): array
    {
        return ['province_id' => $this->district->province_id, 'district_id' => $this->district->id, 'commune_id' => $commune?->id];
    }

    /** Two candidates too many in one commune, two missing in the other. */
    private function fill(): void
    {
        CommuneSeat::query()->create([...$this->at($this->a), 'seats' => 1]);
        CommuneSeat::query()->create([...$this->at($this->b), 'seats' => 2]);
        $this->candidate($this->a, 'reserve', 1, ['gender' => 'female', 'first_name' => 'Reserve']);
        $this->candidate($this->a, 'full', 2, ['gender' => 'male', 'first_name' => 'Second']);
        $this->candidate($this->a, 'full', 1, ['gender' => 'female', 'first_name' => '=1+1', 'last_name' => 'X', 'phone' => '012 345 678', 'date_of_birth' => '1965-10-04'], ['address' => '=2+2', 'office_code' => '0125']);
        $this->candidate($this->a, 'full', 3, ['gender' => 'male']);
        PartyAgent::query()->create([...$this->at($this->b), 'office_code' => '2125', 'staff_id' => Staff::factory()->create(['gender' => 'female'])->id]);
        PartyAgent::query()->create([...$this->at($this->b), 'office_code' => '999', 'staff_id' => Staff::factory()->create(['gender' => 'male'])->id]);
    }

    /** @return array<string, string> file name => content */
    private function unzip(string $xlsx): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $xlsx);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);

        return $files;
    }

    public function test_the_summary_counts_each_level_and_one_commune_never_hides_anothers_shortage(): void
    {
        $this->fill();
        // Another year is not counted.
        CommuneSeat::query()->create([...$this->at($this->a), 'election_year' => 2022, 'seats' => 9]);
        $totals = ['seats' => 3, 'full' => 3, 'full_women' => 1, 'reserve' => 1, 'reserve_women' => 1, 'agents' => 2, 'agents_women' => 1, 'shortage' => 2];

        $url = '/api/v1/party-report/summary?election_year=2027';
        $all = $this->getJson($url)->assertOk()->assertJsonPath('data.level', 'province')->assertJsonPath('data.place', null);
        $this->assertSame($totals, $all->json('data.totals'));
        $this->assertSame([$this->district->province_id], array_column(array_column($all->json('data.rows'), 'place'), 'id'));
        $this->getJson("{$url}&province_id={$this->district->province_id}")->assertOk()->assertJsonPath('data.level', 'district')->assertJsonPath('data.rows.0.shortage', 2);

        $empty = Commune::factory()->create(['district_id' => $this->district->id]);
        $rows = $this->getJson("{$url}&district_id={$this->district->id}")->assertOk()->assertJsonPath('data.level', 'commune')->json('data.rows');
        $this->assertSame([$this->a->id, $this->b->id, $empty->id], array_column(array_column($rows, 'place'), 'id'));
        $this->assertSame([0, 2, 0], array_column($rows, 'shortage'));
        $this->assertSame([3, 0, 0], array_column($rows, 'full'));
        $this->assertCount(1, $this->getJson("{$url}&commune_id={$this->b->id}")->json('data.rows'));

        $this->getJson("/api/v1/party-report/summary?election_year=2031&district_id={$this->district->id}")->assertOk()->assertJsonPath('data.totals.seats', 0)->assertJsonCount(3, 'data.rows');
    }

    public function test_the_pages_follow_the_partys_workbook(): void
    {
        $this->fill();
        PartyReportSetting::query()->create(['candidate_ref' => 'បបជ', 'agent_ref' => 'ហសប', 'approver_name' => 'Approver']);
        $documents = app(PartyDocuments::class);
        $sheets = $documents->sheets(2027, $this->place(), 'all', false);
        $this->assertSame(['របាយការណ៍សរុប', 'ពញាពន់', 'សំរោង', 'ភ្នាក់ងារពញាពន់', 'ភ្នាក់ងារសំរោង'], array_column($sheets, 'name'));

        [$summary, $candidates, , , $agents] = $sheets;
        $this->assertStringContainsString('២សង្កាត់', $summary['subject']);
        $this->assertSame([[1, 'សង្កាត់ពញាពន់', 1, 3, 1, 1, 1], [2, 'សង្កាត់សំរោង', 2, 0, 0, 0, 0], [null, 'សរុប', 3, 3, 1, 1, 1]], $summary['rows']);
        $this->assertStringEndsWith('បបជ', $summary['left'][2]);

        // Full in order, then reserve; blank numbered lines after them.
        $this->assertSame([1, '=1+1 X', 'ស្រី', '04-10-1965', '=2+2', '0125', '012 345 678', null, 'ពេញសិទ្ធិ'], $candidates['rows'][0]);
        $this->assertSame(['ពេញសិទ្ធិ', 'ពេញសិទ្ធិ', 'ពេញសិទ្ធិ', 'បម្រុង', null], array_column(array_slice($candidates['rows'], 0, 5), 8));
        $this->assertCount(14, $candidates['rows']);
        $this->assertSame([['សរុប', 4], ['ស្រី', 2]], $candidates['totals']);

        $this->assertSame(['999', '2125', null], array_column(array_slice($agents['rows'], 0, 3), 5));
        $this->assertStringEndsWith('ហសប', $agents['left'][2]);
        foreach ($sheets as $sheet) {
            $this->assertCount(count($sheet['widths']), $sheet['rows'][0]);
        }

        // With papers: the remark and a mark per paper received, before the status.
        PartyPaper::query()->create(['election_year' => 2027, 'staff_id' => CommuneMember::query()->where('role', 'full')->where('position', 1)->value('staff_id'), 'type' => 'office']);
        [$withPapers] = $documents->sheets(2027, $this->place($this->a), 'candidates', true);
        $this->assertSame([null, null, 'យ', null, 'ពេញសិទ្ធិ'], array_slice($withPapers['rows'][0], 8));

        $html = $documents->html($sheets);
        $this->assertSame(5, substr_count($html, 'class="page"'));
        $this->assertStringContainsString('Approver', $html);
    }

    public function test_only_the_ticked_communes_are_exported(): void
    {
        $this->fill();
        $c = Commune::factory()->create(['district_id' => $this->district->id, 'name_km' => 'សង្កាត់ព្រែកព្នៅ']);
        CommuneSeat::query()->create([...$this->at($c), 'seats' => 5]);
        $this->candidate($c, 'full', 1);

        $sheets = app(PartyDocuments::class)->sheets(2027, [...$this->place(), 'commune_ids' => [$this->a->id, $this->b->id]], 'all', false);
        $this->assertSame(['របាយការណ៍សរុប', 'ពញាពន់', 'សំរោង', 'ភ្នាក់ងារពញាពន់', 'ភ្នាក់ងារសំរោង'], array_column($sheets, 'name'));
        $this->assertStringContainsString('២សង្កាត់', $sheets[0]['subject']);
        $this->assertSame([null, 'សរុប', 3, 3, 1, 1, 1], $sheets[0]['rows'][2]);

        $url = "/api/v1/party-report/export?election_year=2027&district_id={$this->district->id}";
        $count = fn (string $query) => count(preg_grep('#^xl/worksheets/sheet\d+\.xml$#', array_keys($this->unzip((string) $this->get($url.$query)->assertOk()->getContent()))));
        $this->assertSame(3, $count('&format=xlsx&document=candidates'));
        $this->assertSame(2, $count("&format=xlsx&document=candidates&commune_ids[]={$this->a->id}&commune_ids[]={$c->id}"));
        $one = $this->get("{$url}&format=xlsx&document=all&commune_ids[]={$this->b->id}")->assertOk();
        $files = $this->unzip((string) $one->getContent());
        $this->assertCount(3, preg_grep('#^xl/worksheets/sheet\d+\.xml$#', array_keys($files)));
        $this->assertStringContainsString('សំរោង', $files['xl/worksheets/sheet2.xml']);
        $this->assertStringNotContainsString('ពញាពន់', implode('', $files));

        // Two ticked communes are two pages, so no image; a commune outside the pick is refused.
        $this->getJson("{$url}&format=png&document=candidates&commune_ids[]={$this->a->id}&commune_ids[]={$c->id}")->assertJsonValidationErrors('document');
        $other = Commune::factory()->create(['district_id' => District::factory()->create(['province_id' => $this->district->province_id])->id]);
        $this->getJson("{$url}&format=xlsx&document=all&commune_ids[]={$this->a->id}&commune_ids[]={$other->id}")->assertJsonValidationErrors('commune_ids');
        $this->getJson("{$url}&format=xlsx&document=all&commune_id={$this->a->id}&commune_ids[]={$this->b->id}")->assertJsonValidationErrors('commune_ids');
    }

    public function test_excel_keeps_details_as_text_and_takes_the_heading(): void
    {
        $this->fill();
        $this->putJson('/api/v1/party-report/settings', ['party_name' => 'Our Party', 'motto' => 'Our motto', 'candidate_ref' => null, 'agent_ref' => null, 'approver_name' => null])
            ->assertOk()->assertJsonPath('data.party_name', 'Our Party');
        $this->putJson('/api/v1/party-report/settings', ['party_name' => 'New Party', 'motto' => null, 'candidate_ref' => null, 'agent_ref' => null, 'approver_name' => null])->assertOk();
        $this->assertSame(1, PartyReportSetting::query()->count());

        $res = $this->get("/api/v1/party-report/export?format=xlsx&document=all&election_year=2027&district_id={$this->district->id}")->assertOk();
        $files = $this->unzip((string) $res->getContent());
        $this->assertCount(5, preg_grep('#^xl/worksheets/sheet\d+\.xml$#', array_keys($files)));
        $candidates = $files['xl/worksheets/sheet2.xml'];
        $this->assertStringContainsString('New Party', $candidates);
        $this->assertStringContainsString('=1+1 X', $candidates);
        $this->assertStringContainsString('=2+2', $candidates);
        $this->assertStringContainsString('shrinkToFit="true"', $files['xl/styles.xml']);
        foreach ($files as $name => $xml) {
            if (str_starts_with($name, 'xl/worksheets/sheet')) {
                $this->assertStringNotContainsString('<f>', $xml);
                // Excel fits every row with text: a set height cuts Khmer letters off.
                preg_match_all('#<row [^>]*ht="[^>]*>(.*?)</row>#s', $xml, $fixed);
                $this->assertStringNotContainsString('<t', implode('', $fixed[1]), $name);
                $this->assertStringNotContainsString('<v>', implode('', $fixed[1]), $name);
            }
            if (str_ends_with($name, '.xml')) {
                $this->assertNotFalse(simplexml_load_string($xml), $name);
            }
        }
    }

    public function test_the_logo_is_added_to_every_sheet(): void
    {
        $this->fill();
        $documents = app(PartyDocuments::class);
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $logo = (string) tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($path, $documents->excel($documents->sheets(2027, $this->place(), 'candidates', false)));
        imagejpeg(imagecreatetruecolor(40, 20), $logo);

        $before = (string) file_get_contents($path);
        XlsxLogo::add($path, null);
        file_put_contents($logo.'.txt', 'not a picture');
        XlsxLogo::add($path, $logo.'.txt');
        $this->assertSame($before, file_get_contents($path));

        XlsxLogo::add($path, $logo);
        $files = $this->unzip((string) file_get_contents($path));
        array_map('unlink', [$path, $logo, $logo.'.txt']);

        $this->assertStringStartsWith("\x89PNG", $files['xl/media/logo.png']);
        $this->assertStringContainsString('Extension="png"', $files['[Content_Types].xml']);
        foreach ([1, 2] as $n) {
            $this->assertStringContainsString('<drawing r:id="rIdLogo"/>', $files["xl/worksheets/sheet{$n}.xml"]);
            $this->assertStringContainsString("drawings/logo{$n}.xml", $files["xl/worksheets/_rels/sheet{$n}.xml.rels"]);
            $this->assertStringContainsString("/xl/drawings/logo{$n}.xml", $files['[Content_Types].xml']);
            foreach (["xl/worksheets/sheet{$n}.xml", "xl/worksheets/_rels/sheet{$n}.xml.rels", "xl/drawings/logo{$n}.xml", "xl/drawings/_rels/logo{$n}.xml.rels"] as $part) {
                $this->assertNotFalse(simplexml_load_string($files[$part]), $part);
            }
        }
    }

    public function test_the_dashboard_counts_candidates_and_agents_at_every_level(): void
    {
        $this->fill();
        // More people in another province, so it comes first; another year is not counted.
        $far = Commune::factory()->create(['district_id' => District::factory()->create(['province_id' => Province::factory()->create()->id])->id]);
        $there = ['election_year' => 2027, 'province_id' => $far->district->province_id, 'district_id' => $far->district_id, 'commune_id' => $far->id];
        foreach (range(1, 7) as $i) {
            PartyAgent::query()->create([...$there, 'staff_id' => Staff::factory()->create(['gender' => 'male'])->id]);
        }
        $this->candidate($this->b, 'full', 1, [], ['election_year' => 2022]);

        $url = '/api/v1/party-report/dashboard';
        $this->getJson($url)->assertForbidden(); // Candidates & Agents alone does not open it.
        $this->actingAsAdminWithPermissions([Permissions::PARTY_DASHBOARD_VIEW]);
        $this->getJson('/api/v1/party-report/summary')->assertForbidden();

        $all = $this->getJson($url)->assertOk()->assertJsonPath('data.election_year', 2027)->assertJsonPath('data.years', [2027, 2022])->json('data');
        $this->assertSame(['full' => 3, 'full_women' => 1, 'reserve' => 1, 'reserve_women' => 1, 'agents' => 9, 'agents_women' => 1], $all['totals']);
        $ids = fn (array $data, string $level) => array_column(array_column($data['levels'][$level], 'place'), 'id');
        $this->assertSame([$there['province_id'], $this->district->province_id], $ids($all, 'province'));
        $this->assertSame([$far->district_id, $this->district->id], $ids($all, 'district'));
        $this->assertSame([$far->id, $this->a->id, $this->b->id], $ids($all, 'commune'));
        $this->assertSame([0, 3, 0], array_column($all['levels']['commune'], 'full'));
        $this->assertSame([7, 0, 2], array_column($all['levels']['commune'], 'agents'));
        $this->assertSame([], $all['levels']['province'][0]['within']);
        $this->assertSame([$this->district->id, $this->district->province_id], array_column($all['levels']['commune'][1]['within'], 'id'));
        // Every level adds up to the totals.
        foreach ($all['levels'] as $rows) {
            $this->assertSame([3, 1, 9], [array_sum(array_column($rows, 'full')), array_sum(array_column($rows, 'reserve')), array_sum(array_column($rows, 'agents'))]);
        }

        $picked = $this->getJson("{$url}?election_year=2027&province_id={$this->district->province_id}&district_id={$this->district->id}")->assertOk()->json('data');
        $this->assertSame([[$this->district->province_id], [$this->district->id], [$this->a->id, $this->b->id]], [$ids($picked, 'province'), $ids($picked, 'district'), $ids($picked, 'commune')]);
        $this->assertSame([2, $this->district->id], [$picked['totals']['agents'], $picked['place']['id']]);
        $this->assertSame([$this->b->id], $ids($this->getJson("{$url}?election_year=2027&commune_id={$this->b->id}")->json('data'), 'commune'));
        $this->getJson("{$url}?election_year=2031")->assertOk()->assertJsonPath('data.totals.agents', 0)->assertJsonPath('data.levels.province', []);
    }

    public function test_places_images_and_permissions_are_checked(): void
    {
        $url = '/api/v1/party-report/export?election_year=2027';
        $district = "&district_id={$this->district->id}";
        $other = Commune::factory()->create(['district_id' => District::factory()->create(['province_id' => $this->district->province_id])->id]);

        $this->getJson("{$url}&format=xlsx&document=all")->assertJsonValidationErrors('district_id');
        $this->getJson("{$url}&format=xlsx&document=all&district_id=999999")->assertJsonValidationErrors('district_id');
        $this->getJson("{$url}&format=xlsx&document=all{$district}&commune_id={$other->id}")->assertJsonValidationErrors('district_id');
        $this->getJson("{$url}&format=doc&document=all{$district}")->assertJsonValidationErrors('format');
        // An image is one page.
        $this->getJson("{$url}&format=png&document=candidates{$district}")->assertJsonValidationErrors('document');

        $this->actingAsAdminWithPermissions([Permissions::COMMUNE_MEMBERS_VIEW]);
        $this->getJson('/api/v1/party-report/settings')->assertOk()->assertJsonPath('data.party_name', null);
        $this->putJson('/api/v1/party-report/settings', [])->assertForbidden();
        $this->get("{$url}&format=xlsx&document=summary{$district}")->assertOk();

        $this->actingAsAdminWithPermissions([Permissions::STAFF_VIEW]);
        $this->getJson('/api/v1/party-report/summary')->assertForbidden();
        $this->getJson('/api/v1/party-report/settings')->assertForbidden();
        $this->getJson("{$url}&format=xlsx&document=summary{$district}")->assertForbidden();
    }
}
