<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\CommuneMember;
use App\Models\CommuneSeat;
use App\Models\PartyAgent;
use App\Models\Position;
use App\Models\Staff;
use App\Support\Geography\PlaceMatcher;
use App\Support\Geography\Places;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Political Party > Candidates & Agents: load an election year's candidates,
 * agents and council seats from Excel (PartyImportFile reads the file).
 * preview() shows what would be saved; run() saves exactly that.
 *
 * Each row is an HRM staff member: found by employee code, or by name and
 * gender, or added as a new person under the Candidate / Agent position
 * (never with a login). A person found by name is used without asking only
 * when their birth date or phone is the same, or when they are already on
 * this list in this commune; anyone else with that name has to be chosen.
 * Nobody's staff details are changed, papers are only ever ticked, and an
 * empty cell never clears what a row already has.
 */
final class CommuneMemberImport
{
    public const NEW = 'new';

    /** Anything but a digit, to compare phones. */
    private const NOT_DIGIT = '/\D+/';

    public function __construct(
        private readonly TenantContext $context,
        private readonly PartyImportFile $file,
        private readonly CommuneMemberLists $lists,
        private readonly PartyPeople $people,
        private readonly PartyPapers $papers,
        private readonly PlaceMatcher $places,
    ) {}

    /**
     * What the file would save. `token` changes when the file, the staff or
     * the lists do, so run() never saves something that was not shown.
     *
     * Each row's `options` are the staff (`staff:5`) or the file's candidate
     * (`row:1-9`) it may be, besides a new person; `choice` is the suggested
     * one, or null when somebody has to choose.
     *
     * @return array{token: string, rows: list<array<string, mixed>>, seats: list<array<string, mixed>>, unknown_seats: list<string>, problems: list<array{sheet: string, row: int, message: string}>}
     */
    public function preview(string $path, int $year): array
    {
        return $this->present($this->plan($path, $year));
    }

    /**
     * Save the file. Nothing is saved when there is a problem.
     *
     * @param  array<string, string>  $choices  row key => one of its options, or "new"
     * @return array{added: int, moved: int, updated: int, agents: int, new_staff: int, seats: int, problems: list<array{sheet: string, row: int, message: string}>}
     */
    public function run(string $path, int $year, string $token, array $choices, bool $saveSeats): array
    {
        // Both connections: people and lists are the school's, the role of a new party position is central.
        return DB::transaction(fn () => DB::connection('tenant')->transaction(function () use ($path, $year, $token, $choices, $saveSeats) {
            // One import at a time per school: a second click waits, then finds the preview has changed.
            DB::connection('tenant')->select('select pg_advisory_xact_lock(hashtext(?))', ['party-import:'.$this->context->idOrFail()]);

            $result = ['added' => 0, 'moved' => 0, 'updated' => 0, 'agents' => 0, 'new_staff' => 0, 'seats' => 0, 'problems' => []];
            $plan = $this->plan($path, $year);
            if ($plan['problems'] === [] && ! hash_equals($plan['token'], $token)) {
                $plan['problems'][] = ['sheet' => '', 'row' => 0, 'message' => __('party.members.changed')];
            }
            if ($plan['problems'] === []) {
                [$chosen, $plan['problems']] = $this->chosen($plan['people'], $choices);
            }
            if ($plan['problems'] !== []) {
                return [...$result, 'problems' => $plan['problems']];
            }

            // Each candidate list in its numbers' order (rows without No. after, in file order), then the agents.
            $rows = $plan['people'];
            $order = array_flip(array_keys($rows));
            uksort($rows, fn ($a, $b) => [$this->rank($rows[$a]), $order[$a]] <=> [$this->rank($rows[$b]), $order[$b]]);

            $staffIds = [];
            foreach ($rows as $key => $row) {
                $choice = $chosen[$key];
                if ($choice === self::NEW) {
                    $details = array_intersect_key($row, array_flip(['first_name', 'last_name', 'gender', 'date_of_birth', 'national_id', 'phone']));
                    [$staff] = $this->people->create($row['list'] === PartyImportFile::AGENT ? Position::PARTY_AGENT : Position::PARTY_CANDIDATE, $details, false);
                    $staffIds[$key] = $staff->id;
                    $result['new_staff']++;
                } else {
                    [$kind, $id] = explode(':', $choice, 2);
                    $staffIds[$key] = $kind === 'row' ? $staffIds[$id] : (int) $id;
                }
                $result[$this->save($row, $year, $staffIds[$key])]++;
                foreach ($row['papers'] as $type) {
                    $this->papers->tick($year, $staffIds[$key], $type, true);
                }
            }
            foreach ($saveSeats ? $plan['seats'] : [] as $seat) {
                CommuneSeat::query()->updateOrCreate(['election_year' => $year, 'commune_id' => $seat['commune_id']], $seat);
                $result['seats']++;
            }

            return $result;
        }));
    }

    /** An empty workbook with the headings and sample rows, in English or Khmer. */
    public function template(string $locale): string
    {
        $km = $locale === 'km';
        $headings = $km
            ? ['ខេត្ត', 'ស្រុក', 'ឃុំ', 'ប្រភេទ', 'លេខរៀង', 'អត្តលេខ', 'នាមត្រកូល', 'នាមខ្លួន', 'ភេទ', 'ថ្ងៃខែឆ្នាំកំណើត', 'អត្តសញ្ញាណប័ណ្ណ', 'ទូរស័ព្ទ', 'អាសយដ្ឋាន', 'លេខការិ. បោះឆ្នោត', 'កម្រិតវប្បធម៌', 'កំណត់សម្គាល់']
            : ['Province', 'District', 'Commune', 'Type', 'No.', 'Employee code', 'First name', 'Last name', 'Gender', 'Birth date', 'ID card', 'Phone', 'Address', 'Election office no.', 'Education level', 'Remark'];
        $place = ['Battambang', 'Sangkae', 'Anlong Vil'];

        $path = (string) tempnam(sys_get_temp_dir(), 'members');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($km ? 'បេក្ខជន' : 'Candidates');
        $writer->addRow(Row::fromValues($headings, (new Style)->setFontBold()));
        $writer->addRow(Row::fromValues([...$place, $km ? 'ពេញសិទ្ធិ' : 'Full', 1, 'EMP0001']));
        $writer->addRow(Row::fromValues([...$place, $km ? 'បម្រុង' : 'Reserve', 1, '', 'សុខ', 'ដារ៉ា', $km ? 'ប្រុស' : 'Male', '31-12-1980', '', '012345678', '', '0125', '', '']));
        $writer->addRow(Row::fromValues([...$place, $km ? 'ភ្នាក់ងារ' : 'Agent', '', '', 'ចាន់', 'បុប្ផា', $km ? 'ស្រី' : 'Female', '', '', '', '', '0126', '', '']));
        $writer->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** @param  array<string, mixed>  $row */
    private function save(array $row, int $year, int $staffId): string
    {
        $data = [
            'election_year' => $year,
            'province_id' => $row['province_id'],
            'district_id' => $row['district_id'],
            'commune_id' => $row['commune_id'],
            'staff_id' => $staffId,
            // An empty cell keeps what is there.
            ...array_filter(array_intersect_key($row, array_flip(['address', 'office_code', 'remark'])), fn ($v) => $v !== null),
            ...($row['address'] === null ? [] : ['village_id' => $this->places->villageIn($row['commune_id'], $row['address'])]),
        ];

        if ($row['list'] === PartyImportFile::AGENT) {
            $agent = PartyAgent::query()->firstOrNew(['election_year' => $year, 'staff_id' => $staffId]);
            $result = match (true) {
                ! $agent->exists => 'agents',
                $agent->commune_id !== $row['commune_id'] => 'moved',
                default => 'updated',
            };
            $agent->fill([...$this->leftVillage($agent, $row), ...$data])->save();

            return $result;
        }

        $member = CommuneMember::query()->firstOrNew(['election_year' => $year, 'staff_id' => $staffId]);
        $result = match (true) {
            ! $member->exists => 'added',
            [$member->commune_id, $member->role] !== [$row['commune_id'], $row['role']] => 'moved',
            default => 'updated',
        };
        $this->lists->place($member, [
            ...$this->leftVillage($member, $row),
            ...$data,
            ...($row['education'] === null ? [] : ['education' => $row['education']]),
            'role' => $row['role'],
            'position' => $row['position'],
        ]);

        return $result;
    }

    /**
     * Moving to another commune leaves the village picked in the old one.
     *
     * @param  array<string, mixed>  $row
     * @return array{village_id?: null}
     */
    private function leftVillage(CommuneMember|PartyAgent $person, array $row): array
    {
        return $person->exists && $person->commune_id !== $row['commune_id'] ? ['village_id' => null] : [];
    }

    /** @param  array<string, mixed>  $row */
    private function rank(array $row): array
    {
        return $row['list'] === PartyImportFile::AGENT ? [1, 0, '', 0] : [0, $row['commune_id'], $row['role'], $row['position'] ?? PHP_INT_MAX];
    }

    /**
     * Each row's person, checked: one of its options, and on a list once.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, string>  $choices
     * @return array{0: array<string, string>, 1: list<array{sheet: string, row: int, message: string}>}
     */
    private function chosen(array $rows, array $choices): array
    {
        $chosen = [];
        $problems = [];
        foreach ($rows as $key => $row) {
            $choice = $row['fixed'] ? $row['choice'] : ($choices[$key] ?? null);
            if ($choice === null || ($choice !== self::NEW && ! in_array($choice, array_column($row['options'], 'value'), true))) {
                $problems[] = ['sheet' => $row['sheet'], 'row' => $row['row'], 'message' => __('party.members.choosePerson', ['name' => $row['name']])];

                continue;
            }
            $chosen[$key] = $choice;
        }

        $seen = [];
        foreach ($chosen as $key => $choice) {
            // An agent who is a candidate in this file is whoever that candidate is.
            $person = str_starts_with($choice, 'row:') ? ($chosen[substr($choice, 4)] ?? $choice) : $choice;
            $person = $person === self::NEW ? 'new:'.($choice === self::NEW ? $key : substr($choice, 4)) : $person;
            if (isset($seen[$rows[$key]['list']][$person])) {
                $problems[] = ['sheet' => $rows[$key]['sheet'], 'row' => $rows[$key]['row'], 'message' => __('party.members.personTwice', ['name' => $rows[$key]['name']])];
            }
            $seen[$rows[$key]['list']][$person] = true;
        }

        return [$chosen, array_slice($problems, 0, 50)];
    }

    /**
     * The file's rows with who each may be.
     *
     * @return array{token: string, people: array<string, array<string, mixed>>, seats: list<array<string, mixed>>, unknown_seats: list<string>, problems: list<array{sheet: string, row: int, message: string}>}
     */
    private function plan(string $path, int $year): array
    {
        $file = $this->file->read($path);
        $staff = Staff::query()->with('position')->orderBy('id')->get();
        $byCode = $staff->whereNotNull('employee_code')->keyBy(fn (Staff $s) => mb_strtolower(trim((string) $s->employee_code)));
        /** @var array<string, array<int, Staff>> $byName */
        $byName = [];
        foreach ($staff as $person) {
            // The family name may be in either box.
            foreach ([[$person->first_name, $person->last_name], [$person->last_name, $person->first_name]] as $names) {
                $byName[$this->nameKey(...$names)][$person->id] = $person;
            }
        }
        $onList = [
            PartyImportFile::CANDIDATE => CommuneMember::query()->where('election_year', $year)->get()->keyBy('staff_id'),
            PartyImportFile::AGENT => PartyAgent::query()->where('election_year', $year)->get()->keyBy('staff_id'),
        ];

        $rows = [];
        $codes = [];
        foreach ($file['people'] as $row) {
            $row += ['fixed' => false, 'options' => [], 'choice' => null, 'repeats' => null];
            if ($row['code'] !== null) {
                $person = $byCode->get(mb_strtolower($row['code']));
                if ($person === null || isset($codes[$row['list']][$person->id])) {
                    $message = $person === null ? 'party.members.staffNotFound' : 'party.members.staffTwice';
                    $file['problems'][] = ['sheet' => $row['sheet'], 'row' => $row['row'], 'message' => __($message, ['code' => $row['code']])];

                    continue;
                }
                $codes[$row['list']][$person->id] = true;
                $row = [...$row, 'fixed' => true, 'name' => $person->fullName(), 'choice' => "staff:{$person->id}",
                    'options' => [$this->option($person, $onList[$row['list']])]];
            } else {
                $row['name'] = "{$row['first_name']} {$row['last_name']}";
                $row = $this->match($row, $byName[$this->nameKey($row['first_name'], $row['last_name'])] ?? [], $onList[$row['list']]);
            }
            $rows[$row['key']] = $row;
        }
        $rows = $this->withinFile($rows);

        $current = CommuneSeat::query()->where('election_year', $year)->whereIn('commune_id', array_column($file['seats'], 'commune_id'))->pluck('seats', 'commune_id');
        $plan = [
            'people' => $rows,
            'seats' => $file['seats'],
            'current_seats' => $current->all(),
            'unknown_seats' => $file['unknown_seats'],
            'problems' => array_slice($file['problems'], 0, 50),
        ];

        return ['token' => hash('sha256', $year.json_encode($plan, JSON_THROW_ON_ERROR)), ...$plan];
    }

    /**
     * Who in Staff the row may be, by name and gender, and which of them it surely is.
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, Staff>  $named
     * @param  Collection<int, covariant CommuneMember|PartyAgent>  $onList  by staff id
     * @return array<string, mixed>
     */
    private function match(array $row, array $named, Collection $onList): array
    {
        $sure = [];
        $here = [];
        foreach ($named as $person) {
            if ($this->differs($row['gender'], $person->gender)) {
                continue;
            }
            $row['options'][] = $this->option($person, $onList);
            $born = $person->date_of_birth?->toDateString();
            $listedHere = $onList->get($person->id)?->commune_id === $row['commune_id'];
            if ($this->differs($row['date_of_birth'], $born)) {
                continue;
            }
            $samePhone = $this->same($this->phoneKey($row['phone']), $this->phoneKey($person->phone));
            $otherPhone = $this->differs($this->phoneKey($row['phone']), $this->phoneKey($person->phone));
            if ($this->same($row['date_of_birth'], $born) || $samePhone || ($listedHere && ! $otherPhone)) {
                $sure[] = "staff:{$person->id}";
                if ($listedHere) {
                    $here[] = "staff:{$person->id}";
                }
            }
        }
        $row['choice'] = match (true) {
            $row['options'] === [] => self::NEW,
            count($sure) === 1 => $sure[0],
            count($here) === 1 => $here[0],
            default => null,
        };

        return $row;
    }

    /**
     * The same person twice in the file: an agent may be one of its
     * candidates; a name that comes back on the same list is pointed out;
     * and nobody is suggested for two rows of one list.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function withinFile(array $rows): array
    {
        $candidates = [];
        $first = [];
        foreach ($rows as $key => $row) {
            $name = $this->nameKey($row['name'], null);
            if ($row['list'] === PartyImportFile::CANDIDATE) {
                $candidates[$name][] = $key;
            }
            if (isset($first[$row['list']][$name])) {
                $rows[$key]['repeats'] = $first[$row['list']][$name];
            }
            $first[$row['list']][$name] ??= ['sheet' => $row['sheet'], 'row' => $row['row']];
        }

        foreach ($rows as $key => $row) {
            if ($row['list'] !== PartyImportFile::AGENT || $row['fixed']) {
                continue;
            }
            $sure = [];
            foreach ($candidates[$this->nameKey($row['name'], null)] ?? [] as $candidateKey) {
                $candidate = $rows[$candidateKey];
                if ($candidate['fixed'] || $this->differs($row['gender'], $candidate['gender'])) {
                    continue;
                }
                $rows[$key]['options'][] = ['value' => "row:{$candidateKey}", 'kind' => 'row', 'name' => $candidate['name'], 'sheet' => $candidate['sheet'], 'row' => $candidate['row']];
                $sameAddress = $row['commune_id'] === $candidate['commune_id'] && $this->same($row['address'], $candidate['address']);
                if (! $this->differs($row['date_of_birth'], $candidate['date_of_birth'])
                    && ! $this->differs($this->phoneKey($row['phone']), $this->phoneKey($candidate['phone']))
                    && ($sameAddress || $this->same($row['date_of_birth'], $candidate['date_of_birth']))) {
                    $sure[] = "row:{$candidateKey}";
                }
            }
            if ($rows[$key]['options'] !== $row['options'] && ($row['choice'] === null || $row['choice'] === self::NEW)) {
                $rows[$key]['choice'] = count($sure) === 1 ? $sure[0] : null;
            }
        }

        $taken = [];
        foreach ($rows as $row) {
            if ($row['fixed']) {
                $taken[$row['list']][$row['choice']] = true;
            }
        }
        foreach ($rows as $key => $row) {
            if ($row['fixed'] || $row['choice'] === null || $row['choice'] === self::NEW) {
                continue;
            }
            if (isset($taken[$row['list']][$row['choice']])) {
                $rows[$key]['choice'] = null;
            }
            $taken[$row['list']][$row['choice']] = true;
        }

        return $rows;
    }

    /**
     * @param  Collection<int, covariant CommuneMember|PartyAgent>  $onList  by staff id
     * @return array<string, mixed>
     */
    private function option(Staff $person, Collection $onList): array
    {
        $on = $onList->get($person->id);

        return [
            'value' => "staff:{$person->id}",
            'kind' => 'staff',
            'name' => $person->fullName(),
            'employee_code' => $person->employee_code,
            'date_of_birth' => $person->date_of_birth?->toDateString(),
            'phone' => $person->phone,
            'position' => $person->position?->name,
            'on' => $on === null ? null : ['commune_id' => $on->commune_id, 'role' => $on instanceof CommuneMember ? $on->role : null],
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function present(array $plan): array
    {
        $places = collect($plan['people'])->pluck('commune_id')
            ->merge(array_column($plan['seats'], 'commune_id'))
            ->merge(collect($plan['people'])->flatMap(fn ($row) => array_map(fn ($o) => $o['on']['commune_id'] ?? null, $row['options'])))
            ->filter()->unique()->map(fn (int $id) => ['commune_id' => $id])->values();
        $namer = Places::namer($places);
        $commune = fn (?int $id) => $id === null ? null : $namer(['commune_id' => $id])['commune'];

        return [
            'token' => $plan['token'],
            'rows' => array_map(fn (array $row) => [
                ...array_intersect_key($row, array_flip(['key', 'sheet', 'row', 'list', 'role', 'name', 'gender', 'date_of_birth', 'phone', 'papers', 'fixed', 'choice', 'repeats'])),
                'commune' => $commune($row['commune_id']),
                'options' => array_map(fn (array $option) => [
                    ...$option,
                    ...(isset($option['on']) ? ['on' => ['commune' => $commune($option['on']['commune_id']), 'role' => $option['on']['role']]] : []),
                ], $row['options']),
            ], array_values($plan['people'])),
            'seats' => array_map(fn (array $seat) => [
                'commune' => $commune($seat['commune_id']),
                'seats' => $seat['seats'],
                'current' => $plan['current_seats'][$seat['commune_id']] ?? null,
            ], $plan['seats']),
            'unknown_seats' => $plan['unknown_seats'],
            'problems' => $plan['problems'],
        ];
    }

    private function nameKey(?string $first, ?string $last): string
    {
        return mb_strtolower((string) preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $first.$last));
    }

    private function phoneKey(?string $phone): ?string
    {
        $digits = (string) preg_replace(self::NOT_DIGIT, '', (string) $phone);

        return $digits === '' ? null : (string) preg_replace('/^(?:00)?855/', '0', $digits);
    }

    /** Both known and equal. */
    private function same(?string $a, ?string $b): bool
    {
        return $a !== null && $a !== '' && $a === $b;
    }

    /** Both known and not equal. */
    private function differs(?string $a, ?string $b): bool
    {
        return $a !== null && $a !== '' && $b !== null && $b !== '' && $a !== $b;
    }
}
