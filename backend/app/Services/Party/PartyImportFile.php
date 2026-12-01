<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\CommuneMember;
use App\Support\Geography\PlaceMatcher;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Candidates & Agents import: reads a workbook, saves nothing. Each sheet is
 * one of:
 *
 *   the template      a heading row with Province, District, Commune, Type
 *                     (Full / Reserve / Agent) and an Employee code, or the
 *                     person's details
 *   an official list  the party's own layout, also made by PartyDocuments:
 *                     the place in the title, then a list with គោត្តនាម-នាម
 *                     (with សភាព = candidates, else agents), down to សរុប
 *   the summary       ឈ្មោះសង្កាត់ / ឃុំ and the number of council seats
 *
 * Other sheets are ignored.
 */
final class PartyImportFile
{
    public const AGENT = 'agent';

    public const CANDIDATE = 'candidate';

    /** People in one file, and rows read on one sheet. */
    private const MAX_PEOPLE = 2000;

    private const MAX_SHEET_ROWS = 5000;

    private const MAX_PROBLEMS = 50;

    /** Headings are in the first rows. */
    private const HEADING_ROWS = 20;

    private const TEMPLATE = [
        'province' => 'province', 'ខេត្ត' => 'province', 'ខេត្ត/រាជធានី' => 'province', 'រាជធានី/ខេត្ត' => 'province',
        'district' => 'district', 'ស្រុក' => 'district', 'ស្រុក/ខណ្ឌ' => 'district', 'ស្រុក/ក្រុង/ខណ្ឌ' => 'district',
        'commune' => 'commune', 'ឃុំ' => 'commune', 'ឃុំ/សង្កាត់' => 'commune',
        'employeecode' => 'code', 'staffcode' => 'code', 'code' => 'code', 'អត្តលេខ' => 'code', 'លេខកូដបុគ្គលិក' => 'code',
        'type' => 'type', 'membertype' => 'type', 'ប្រភេទ' => 'type', 'ប្រភេទសមាជិក' => 'type',
        'no.' => 'no', 'no' => 'no', 'order' => 'no', 'លេខរៀង' => 'no', 'ល.រ' => 'no',
        'firstname' => 'first_name', 'នាមត្រកូល' => 'first_name',
        'lastname' => 'last_name', 'នាមខ្លួន' => 'last_name',
        'gender' => 'gender', 'ភេទ' => 'gender',
        'birthdate' => 'date_of_birth', 'ថ្ងៃខែឆ្នាំកំណើត' => 'date_of_birth',
        'idcard' => 'national_id', 'អត្តសញ្ញាណប័ណ្ណ' => 'national_id',
        'phone' => 'phone', 'ទូរស័ព្ទ' => 'phone',
        'address' => 'address', 'អាសយដ្ឋាន' => 'address',
        'electionofficeno.' => 'office_code', 'លេខការិ.បោះឆ្នោត' => 'office_code',
        'educationlevel' => 'education', 'កម្រិតវប្បធម៌' => 'education',
        'remark' => 'remark', 'កំណត់សម្គាល់' => 'remark',
    ];

    private const OFFICIAL = [
        'គោត្តនាម-នាម' => 'name', 'ភេទ' => 'gender', 'ថ្ងៃ-ខែ-ឆ្នាំកំណើត' => 'date_of_birth',
        'អាសយដ្ឋាន' => 'address', 'អាសយដ្ឋានបច្ចុប្បន្ន' => 'address',
        'លេខការិ.បោះឆ្នោត' => 'office_code', 'លេខកូដការិ.' => 'office_code',
        'លេខទូរសព្ទ' => 'phone', 'កម្រិតវប្បធម៌' => 'education', 'សម្គាល់' => 'remark', 'សភាព' => 'type',
        'អត្តសញ្ញាណបណ្ណ' => 'paper:id_card', 'ការិយាល័យ' => 'paper:office',
        'ពាក្យចូលសមាជិក' => 'paper:membership_form', 'ឯកសារផ្សេងៗ' => 'paper:other',
    ];

    /** Type cell => list or role. */
    private const TYPES = [
        'full' => CommuneMember::FULL, 'fullmember' => CommuneMember::FULL, 'f' => CommuneMember::FULL,
        'ពេញសិទ្ធិ' => CommuneMember::FULL, 'ពេញសិទ្ធ' => CommuneMember::FULL, 'សមាជិកពេញសិទ្ធិ' => CommuneMember::FULL,
        'reserve' => CommuneMember::RESERVE, 'reservemember' => CommuneMember::RESERVE, 'r' => CommuneMember::RESERVE,
        'បម្រុង' => CommuneMember::RESERVE, 'សមាជិកបម្រុង' => CommuneMember::RESERVE,
        'agent' => self::AGENT, 'ភ្នាក់ងារ' => self::AGENT,
    ];

    private const GENDERS = [
        'male' => 'male', 'm' => 'male', 'ប្រុស' => 'male', 'ប' => 'male',
        'female' => 'female', 'f' => 'female', 'ស្រី' => 'female', 'ស' => 'female',
        'other' => 'other', 'ផ្សេងៗ' => 'other',
    ];

    private const MONTHS = [
        'មករា' => 1, 'កុម្ភៈ' => 2, 'កុម្ភះ' => 2, 'កុម្ភ:' => 2, 'មីនា' => 3, 'មិនា' => 3, 'មេសា' => 4, 'ឧសភា' => 5,
        'មិថុនា' => 6, 'កក្កដា' => 7, 'សីហា' => 8, 'កញ្ញា' => 9, 'តុលា' => 10, 'វិច្ឆិកា' => 11, 'ធ្នូ' => 12,
    ];

    /** Marks meaning "received" in a papers column. */
    private const RECEIVED = ['យ', 'y', 'yes', '✓', '✔', 'x', '1'];

    /** The longest text each field keeps. */
    private const LENGTHS = [
        'first_name' => 255, 'last_name' => 255, 'national_id' => 50, 'phone' => 32,
        'address' => 255, 'office_code' => 20, 'education' => 255, 'remark' => 2000,
    ];

    /** @var list<array<string, mixed>> */
    private array $people = [];

    /** @var list<array{name: string, seats: int}> */
    private array $summary = [];

    /** @var list<array{sheet: string, row: int, message: string}> */
    private array $problems = [];

    private PlaceMatcher $places;

    /**
     * @return array{people: list<array<string, mixed>>, seats: list<array{province_id: int, district_id: int, commune_id: int, seats: int}>, unknown_seats: list<string>, problems: list<array{sheet: string, row: int, message: string}>}
     */
    public function read(string $path): array
    {
        $this->people = $this->summary = $this->problems = [];
        $this->places = new PlaceMatcher;

        // Blank rows are kept so a problem names the row seen in Excel.
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        try {
            foreach ($reader->getSheetIterator() as $index => $sheet) {
                $this->sheet((int) $index, $sheet->getName(), $sheet->getRowIterator());
            }
        } finally {
            $reader->close();
        }

        if (count($this->people) > self::MAX_PEOPLE) {
            $this->problem('', 0, __('party.members.tooMany', ['max' => self::MAX_PEOPLE]));
        } elseif ($this->people === [] && $this->problems === []) {
            $this->problem('', 0, __('party.members.nothing'));
        }

        return ['people' => $this->people, ...$this->seats(), 'problems' => $this->problems];
    }

    /** @param  iterable<int, Row>  $rows */
    private function sheet(int $index, string $name, iterable $rows): void
    {
        $above = [];
        $kind = null;
        $columns = [];
        /** @var array<string, mixed> $at an official list's place and list */
        $at = [];
        $read = 0;

        foreach ($rows as $number => $row) {
            if (++$read > self::MAX_SHEET_ROWS || count($this->people) > self::MAX_PEOPLE) {
                // Rows past the limit would be left out without a word.
                if ($read > self::MAX_SHEET_ROWS && $kind !== null && $this->filled($row->getCells())) {
                    $this->problem($name, (int) $number, __('party.members.tooMany', ['max' => self::MAX_SHEET_ROWS]));

                    return;
                }
                if (count($this->people) > self::MAX_PEOPLE) {
                    return;
                }

                continue;
            }
            $cells = array_map($this->value(...), $row->getCells());

            if ($kind === null) {
                [$kind, $columns] = $this->heading($cells);
                if ($kind === null) {
                    if ($read >= self::HEADING_ROWS) {
                        return;
                    }
                    $above[] = trim(implode(' ', array_map(fn ($v) => $this->text($v) ?? '', $cells)));
                }

                continue;
            }

            $values = [];
            foreach ($columns as $column => $field) {
                $values[$field] = $cells[$column] ?? null;
            }
            if ($kind !== 'template' && in_array('សរុប', array_map($this->key(...), array_slice($cells, 0, 3)), true)) {
                return; // the totals, then the signatures
            }
            if (array_filter($values, fn ($v) => $this->text($v) !== null) === []) {
                continue;
            }

            match ($kind) {
                'template' => $this->templateRow($index, $name, (int) $number, $values),
                'summary' => $this->summaryRow($values),
                default => $this->officialRow($index, $name, (int) $number, $values, $above, isset(array_flip($columns)['type']), $at),
            };
        }
    }

    /**
     * What kind of heading row this is, if it is one, and its columns.
     *
     * @param  list<mixed>  $cells
     * @return array{0: string|null, 1: array<int, string>}
     */
    private function heading(array $cells): array
    {
        $keys = array_map(fn ($v) => str_replace('*', '', $this->key($v)), $cells);

        $template = $this->columns($keys, self::TEMPLATE);
        if (array_diff(['province', 'district', 'commune', 'type'], $template) === []
            && (in_array('code', $template, true) || array_diff(['first_name', 'last_name'], $template) === [])) {
            return ['template', $template];
        }
        $official = $this->columns($keys, self::OFFICIAL);
        if (array_diff(['name', 'gender'], $official) === []) {
            return ['official', $official];
        }
        $summary = [];
        foreach ($keys as $column => $key) {
            if (preg_match('/^ឈ្មោះ(សង្កាត់|ឃុំ)/u', $key) === 1) {
                $summary[$column] = 'commune';
            } elseif (str_starts_with($key, 'ចំនួនសមាជិក')) {
                $summary[$column] = 'seats';
            }
        }

        return count($summary) === 2 ? ['summary', $summary] : [null, []];
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, string>  $known
     * @return array<int, string> column => field
     */
    private function columns(array $keys, array $known): array
    {
        $columns = [];
        foreach ($keys as $column => $key) {
            if (isset($known[$key]) && ! in_array($known[$key], $columns, true)) {
                $columns[$column] = $known[$key];
            }
        }

        return $columns;
    }

    /** @param  array<string, mixed>  $values */
    private function templateRow(int $index, string $sheet, int $number, array $values): void
    {
        $place = $this->places->find([
            'province' => $this->text($values['province'] ?? null),
            'district' => $this->text($values['district'] ?? null),
            'commune' => $this->text($values['commune'] ?? null),
        ]);
        if (is_string($place)) {
            $this->problem($sheet, $number, $place);

            return;
        }
        $type = self::TYPES[$this->key($values['type'] ?? null)] ?? null;
        if ($type === null) {
            $this->problem($sheet, $number, __('party.members.typeUnknown'));

            return;
        }
        $no = $this->text($values['no'] ?? null);
        if ($no !== null && (! ctype_digit($this->digits($no)) || (int) $this->digits($no) < 1)) {
            $this->problem($sheet, $number, __('party.members.noNumber'));

            return;
        }

        $this->person($index, $sheet, $number, $values, $place, $type, [
            'code' => $this->text($values['code'] ?? null),
            'first_name' => $this->text($values['first_name'] ?? null),
            'last_name' => $this->text($values['last_name'] ?? null),
            'position' => $no === null || $type === self::AGENT ? null : (int) $this->digits($no),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $above  the lines over the list
     * @param  bool  $withStatus  the list has a full / reserve column
     * @param  array<string, mixed>  $at  this sheet's place, kept after its first person
     */
    private function officialRow(int $index, string $sheet, int $number, array $values, array $above, bool $withStatus, array &$at): void
    {
        $name = $this->text($values['name'] ?? null);
        if ($name === null) {
            // Numbered lines left blank to fill in by hand are fine; a line with details but no name is not.
            $this->problem($sheet, $number, __('party.members.nameNeeded'));

            return;
        }
        if (! array_key_exists('place', $at)) {
            $at['place'] = null;
            foreach (array_reverse($above) as $line) {
                if ($at['place'] = $this->places->findInTitle($line)) {
                    break;
                }
            }
            if ($at['place'] === null) {
                $this->problem($sheet, $number, __('party.members.placeNotFound', ['title' => (string) (array_values(array_filter(array_reverse($above)))[0] ?? '')]));
            }
        }
        if ($at['place'] === null) {
            return;
        }

        if ($withStatus) {
            $type = self::TYPES[$this->key($values['type'] ?? null)] ?? null;
        } else {
            $type = str_contains($this->key(implode(' ', $above).$sheet), 'ភ្នាក់ងារ') ? self::AGENT : null;
        }
        if ($type === null || ($withStatus && $type === self::AGENT)) {
            $this->problem($sheet, $number, __('party.members.typeUnknown'));

            return;
        }

        $parts = explode(' ', $name, 2);
        $papers = [];
        foreach ($values as $field => $value) {
            if (! str_starts_with($field, 'paper:') || $this->text($value) === null) {
                continue;
            }
            if (! in_array($this->key($value), self::RECEIVED, true)) {
                $this->problem($sheet, $number, __('party.members.paperMark', ['value' => (string) $this->text($value)]));

                return;
            }
            $papers[] = substr($field, 6);
        }

        $this->person($index, $sheet, $number, $values, $at['place'], $type, [
            'code' => null, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? null, 'position' => null, 'papers' => $papers,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array{province_id: int, district_id: int, commune_id: int, ...}  $place
     * @param  array<string, mixed>  $more
     */
    private function person(int $index, string $sheet, int $number, array $values, array $place, string $type, array $more): void
    {
        $person = [
            'key' => "{$index}-{$number}",
            'sheet' => $sheet,
            'row' => $number,
            'list' => $type === self::AGENT ? self::AGENT : self::CANDIDATE,
            'role' => $type === self::AGENT ? null : $type,
            'province_id' => $place['province_id'],
            'district_id' => $place['district_id'],
            'commune_id' => $place['commune_id'],
            'papers' => [],
            'national_id' => $this->text($values['national_id'] ?? null),
            'phone' => $this->phone($values['phone'] ?? null),
            ...collect(['address', 'office_code', 'education', 'remark'])->mapWithKeys(fn ($f) => [$f => $this->text($values[$f] ?? null)])->all(),
            ...$more,
        ];
        if ($person['code'] === null && ($person['first_name'] === null || $person['last_name'] === null)) {
            $this->problem($sheet, $number, __('party.members.nameNeeded'));

            return;
        }

        $gender = $this->text($values['gender'] ?? null);
        $person['gender'] = $gender === null ? null : (self::GENDERS[$this->key($gender)] ?? false);
        if ($person['gender'] === false) {
            $this->problem($sheet, $number, __('party.members.genderUnknown', ['value' => $gender]));

            return;
        }
        $born = $values['date_of_birth'] ?? null;
        $person['date_of_birth'] = $this->date($born);
        if ($person['date_of_birth'] === false) {
            $this->problem($sheet, $number, __('party.members.birthDate', ['value' => $born instanceof DateTimeInterface ? $born->format('d-m-Y') : (string) $this->text($born)]));

            return;
        }
        foreach (self::LENGTHS as $field => $max) {
            if (mb_strlen((string) $person[$field]) > $max) {
                $this->problem($sheet, $number, __('party.members.tooLong', ['value' => mb_substr((string) $person[$field], 0, 30).'…', 'max' => $max]));

                return;
            }
        }

        $this->people[] = $person;
    }

    /** @param  array<string, mixed>  $values */
    private function summaryRow(array $values): void
    {
        $name = $this->text($values['commune'] ?? null);
        $seats = $this->digits((string) $this->text($values['seats'] ?? null));
        if ($name !== null && ctype_digit($seats) && (int) $seats >= 1 && (int) $seats <= 500) {
            $this->summary[] = ['name' => $name, 'seats' => (int) $seats];
        }
    }

    /**
     * The summary names communes only: they are looked up in the district
     * of the file's lists, when those are all in one.
     *
     * @return array{seats: list<array{province_id: int, district_id: int, commune_id: int, seats: int}>, unknown_seats: list<string>}
     */
    private function seats(): array
    {
        $districts = array_unique(array_column($this->people, 'district_id'));
        $seats = [];
        $unknown = [];
        foreach ($this->summary as $line) {
            $commune = count($districts) === 1 ? $this->places->communeIn((int) reset($districts), $line['name']) : null;
            if ($commune === null) {
                $unknown[] = $line['name'];

                continue;
            }
            $seats[$commune] = [
                'province_id' => $this->people[0]['province_id'],
                'district_id' => $this->people[0]['district_id'],
                'commune_id' => $commune,
                'seats' => $line['seats'],
            ];
        }

        return ['seats' => array_values($seats), 'unknown_seats' => $unknown];
    }

    private function problem(string $sheet, int $row, string $message): void
    {
        if (count($this->problems) < self::MAX_PROBLEMS) {
            $this->problems[] = ['sheet' => $sheet, 'row' => $row, 'message' => $message];
        }
    }

    /** @param  array<int, Cell>  $cells */
    private function filled(array $cells): bool
    {
        return array_filter($cells, fn (Cell $c) => $this->text($this->value($c)) !== null) !== [];
    }

    /** A formula's result, not its text. */
    private function value(Cell $cell): mixed
    {
        return $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();
    }

    /** Trimmed, single spaces, no zero-width characters; null when empty. */
    private function text(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d-m-Y');
        }
        if (! is_scalar($value) || is_bool($value)) {
            return null;
        }
        $clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', (string) $value) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        return $clean === '' ? null : $clean;
    }

    /** For comparing headings and short words: lower case, no spaces. */
    private function key(mixed $value): string
    {
        return mb_strtolower(str_replace(' ', '', (string) $this->text($value)));
    }

    /** Khmer digits as 0-9. */
    private function digits(string $text): string
    {
        return strtr($text, ['០' => '0', '១' => '1', '២' => '2', '៣' => '3', '៤' => '4', '៥' => '5', '៦' => '6', '៧' => '7', '៨' => '8', '៩' => '9']);
    }

    private function phone(mixed $value): ?string
    {
        $text = $this->text($value);
        if ($text === null) {
            return null;
        }

        // Excel drops the first 0 of a phone typed as a number.
        return (is_int($value) || is_float($value) ? '0' : '').$this->digits($text);
    }

    /** Y-m-d, null when empty, false when it is not a past date. */
    private function date(mixed $value): string|false|null
    {
        if ($value instanceof DateTimeInterface) {
            $date = $value->format('Y-m-d');
        } else {
            $text = $this->text($value);
            if ($text === null) {
                return null;
            }
            $text = $this->digits($text);
            if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m) === 1) {
                [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('#^(\d{1,2})[-/. ](\d{1,2})[-/. ](\d{4})$#', $text, $m) === 1) {
                [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('/^(\d{1,2})[- ]*(\D+?)[- ]*(\d{4})$/u', $text, $m) === 1 && isset(self::MONTHS[$this->key($m[2])])) {
                [$day, $month, $year] = [(int) $m[1], self::MONTHS[$this->key($m[2])], (int) $m[3]];
            } else {
                return false;
            }
            if (! checkdate($month, $day, $year)) {
                return false;
            }
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        return $date >= '1900-01-01' && $date < CarbonImmutable::today()->toDateString() ? $date : false;
    }
}
