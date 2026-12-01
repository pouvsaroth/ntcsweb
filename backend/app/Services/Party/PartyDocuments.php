<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\CommuneMember;
use App\Models\PartyAgent;
use App\Models\PartyReportSetting;
use App\Models\Staff;
use App\Models\Village;
use App\Services\Pdf\BrowsershotRenderer;
use App\Services\Pdf\KhmerFont;
use App\Services\Pdf\PdfImageEncoder;
use App\Support\Excel\XlsxLogo;
use App\Support\Geography\Places;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Political Party > Candidates & Agents, Summary: the party's official
 * documents for one district (ខណ្ឌ / ស្រុក / ក្រុង) and election year — a
 * summary, then each commune's candidate list and agent list — as Excel,
 * PDF or image. Always in Khmer, laid out like the party's own workbook:
 * heading, table, total / women, signature areas. sheets() builds the
 * pages once; Excel and the PDF / image page draw the same data.
 */
final class PartyDocuments
{
    public const DOCUMENTS = ['all', 'summary', 'candidates', 'agents'];

    public const FORMATS = ['xlsx', 'pdf', 'png'];

    /** Lists are filled up to this many numbered lines, to complete by hand. */
    private const MIN_LINES = 14;

    private const COMMITTEE = 'គណៈកម្មាធិការប្រតិបត្តិ';

    private const TITLE_FONT = 'Khmer OS Muol Light';

    private const TEXT_FONT = 'Khmer OS Battambang';

    private const PAPERS = ['id_card' => 'អត្តសញ្ញាណបណ្ណ', 'office' => 'ការិយាល័យ', 'membership_form' => 'ពាក្យចូលសមាជិក'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly PartySummary $summary,
        private readonly PartyPapers $papers,
        private readonly BrowsershotRenderer $renderer,
    ) {}

    /**
     * The pages of one document for a district, or only some of its communes.
     *
     * `head` is the table's header rows, each cell [text, colspan, rowspan];
     * `signs` are lines [left, right, middle, title font?] under the table.
     *
     * @param  array{province_id: int, district_id: int, commune_id: int|null, commune_ids?: list<int>}  $place  commune_ids: only these communes (none = all)
     * @param  bool  $withPapers  add the remark and papers columns to the lists
     * @return list<array{name: string, left: list<string>, titles: list<string>, subject: string|null, head: list<list<array{0: string, 1: int, 2: int}>>, widths: list<float>, text: list<int>, rows: list<list<int|string|null>>, totals: list<array{0: string, 1: int}>, notes: int, signs: list<array{0: string|null, 1: string|null, 2: string|null, 3: bool}>}>
     */
    public function sheets(int $year, array $place, string $document, bool $withPapers): array
    {
        $settings = PartyReportSetting::current();
        $names = Places::namer(collect([$place]))($place);
        $province = $names['province']['name_km'];
        $district = $names['district']['name_km'];
        $summary = $this->summary->build($year, $place);
        $left = fn (?string $ref) => [self::COMMITTEE.$province, self::COMMITTEE.$district, 'លេខ៖.....................'.$ref];

        $sheets = [];
        if (in_array($document, ['all', 'summary'], true)) {
            $sheets[] = $this->summarySheet($summary, $settings, $province, $district, $left($settings->candidate_ref));
        }

        $communes = array_column($summary['rows'], 'place');
        $lists = array_filter([
            in_array($document, ['all', 'candidates'], true) ? 'candidates' : null,
            in_array($document, ['all', 'agents'], true) ? 'agents' : null,
        ]);
        foreach ($lists as $list) {
            $people = $list === 'candidates' ? $this->candidates($year, $place) : $this->agents($year, $place);
            $received = $this->papers->received($people);
            $villages = $this->villages($people);
            foreach ($communes as $commune) {
                $sheets[] = $this->listSheet(
                    $list, $people->where('commune_id', $commune['id'])->values(), $commune['name_km'], $province, $district,
                    $left($list === 'candidates' ? $settings->candidate_ref : $settings->agent_ref),
                    $settings->agent_ref, $received, $villages, $withPapers,
                );
            }
        }

        return $sheets;
    }

    /** @param  list<array<string, mixed>>  $sheets  see sheets() */
    public function excel(array $sheets): string
    {
        $tenant = $this->context->getOrFail();
        $settings = PartyReportSetting::current();

        $options = new Options;
        $options->setPageSetup(new PageSetup(PageOrientation::PORTRAIT, PaperSize::A4, 0, 1));
        $options->setPageMargin(new PageMargin(0.4, 0.3, 0.4, 0.3));

        $path = (string) tempnam(sys_get_temp_dir(), 'party');
        try {
            $writer = new Writer($options);
            $writer->openToFile($path);
            $used = [];
            foreach ($sheets as $i => $sheet) {
                $page = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $page->setName($this->sheetName($sheet['name'], $used));
                foreach ($sheet['widths'] as $column => $width) {
                    $page->setColumnWidth($width, $column + 1);
                }
                $this->drawSheet($writer, $options, $i, $sheet, $settings->party_name ?: $tenant->name, $settings->motto);
            }
            $writer->close();
            XlsxLogo::add($path, $tenant->logoPath());

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** @param  list<array<string, mixed>>  $sheets  see sheets() */
    public function pdf(array $sheets): string
    {
        return $this->renderer->render($this->html($sheets), 'A4', 8);
    }

    /**
     * One page as an image.
     *
     * @param  array<string, mixed>  $sheet
     */
    public function image(array $sheet): string
    {
        // Chromium can't capture more than 16,384 px in height: very long lists are drawn at normal size.
        return $this->renderer->renderImage($this->html([$sheet]), 210, 297, 8, count($sheet['rows']) > 150 ? 1 : 2);
    }

    /** @param  list<array<string, mixed>>  $sheets  see sheets() */
    public function html(array $sheets): string
    {
        $tenant = $this->context->getOrFail();
        $settings = PartyReportSetting::current();

        return view('pdf.party-documents', [
            'sheets' => $sheets,
            'partyName' => $settings->party_name ?: $tenant->name,
            'motto' => $settings->motto,
            'logoDataUri' => PdfImageEncoder::dataUri($tenant->logoPath()),
            'khmerFontRegular' => KhmerFont::dataUri('Regular'),
            'khmerFontBold' => KhmerFont::dataUri('Bold'),
        ])->render();
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, totals: array<string, int>}  $summary
     * @param  list<string>  $left
     * @return array<string, mixed>
     */
    private function summarySheet(array $summary, PartyReportSetting $settings, string $province, string $district, array $left): array
    {
        $kind = $this->communeWord(array_column(array_column($summary['rows'], 'place'), 'name_km'));
        $counts = fn (array $row) => [$row['seats'], $row['full'], $row['full_women'], $row['reserve'], $row['reserve_women']];
        $rows = array_map(fn (array $row, int $i) => [$i + 1, $row['place']['name_km'], ...$counts($row)], $summary['rows'], array_keys($summary['rows']));
        $rows[] = [null, 'សរុប', ...$counts($summary['totals'])];
        $count = strtr((string) count($summary['rows']), ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩']);

        return [
            'name' => 'របាយការណ៍សរុប',
            'left' => $left,
            'titles' => ['សូមគោរពជូន', 'សហជីវិន ប្រធាន'.self::COMMITTEE.$province],
            'subject' => "កម្មវត្ថុ៖ របាយការណ៍សង្ខេបស្តីអំពីចំនួនបេក្ខជនទាំង {$count}{$kind}",
            'head' => [
                [['ល.រ', 1, 2], ["ឈ្មោះ{$kind}", 1, 2], ["ចំនួនសមាជិក\nក្រុមប្រឹក្សា", 1, 2], ['បេក្ខជនពេញសិទ្ធិ', 2, 1], ['បេក្ខជនបម្រុង', 2, 1]],
                [['សរុប', 1, 1], ['ស្រី', 1, 1], ['សរុប', 1, 1], ['ស្រី', 1, 1]],
            ],
            'widths' => [6.7, 24, 16, 13, 13, 13, 13],
            'text' => [1],
            'rows' => $rows,
            'totals' => [],
            'notes' => 4,
            'signs' => [
                [null, 'ធ្វើនៅ.................ថ្ងៃទី.........ខែ............ឆ្នាំ.............', null, false],
                ['បានឃើញ និងឯកភាព', self::COMMITTEE.$district, null, false],
                [self::COMMITTEE.$province, 'ប្រធាន', null, true],
                ['ប្រធាន', null, null, true],
                [null, null, null, false],
                [null, null, 'បានឃើញ និងឯកភាព', false],
                [null, null, 'ក្រុមការងារបោះឆ្នោត'.$province, true],
                [null, null, 'ប្រធាន', true],
                [null, null, null, false],
                [null, null, null, false],
                [null, null, $settings->approver_name, true],
            ],
        ];
    }

    /**
     * @param  Collection<int, covariant CommuneMember|PartyAgent>  $people
     * @param  list<string>  $left
     * @param  \Closure(int, int): list<string>  $received
     * @param  Collection<string, string>  $villages
     * @return array<string, mixed>
     */
    private function listSheet(string $list, Collection $people, string $commune, string $province, string $district, array $left, ?string $approvalRef, \Closure $received, Collection $villages, bool $withPapers): array
    {
        $candidates = $list === 'candidates';
        // [heading, width, starts at the left?, value]
        $columns = [
            ['គោត្តនាម-នាម', 22, true, fn ($p) => $p->staff?->fullName()],
            ['ភេទ', 7, false, fn ($p) => ['male' => 'ប្រុស', 'female' => 'ស្រី'][$p->staff?->gender] ?? null],
            ['ថ្ងៃ-ខែ-ឆ្នាំកំណើត', 16.7, false, fn ($p) => $p->staff?->date_of_birth?->format('d-m-Y')],
            [$candidates ? 'អាសយដ្ឋាន' : 'អាសយដ្ឋានបច្ចុប្បន្ន', $candidates ? 17 : 22, true, fn ($p) => $p->address ?: $villages->get((string) $p->staff?->village_code)],
            [$candidates ? 'លេខការិ.បោះឆ្នោត' : 'លេខកូដការិ.', 13.7, false, fn ($p) => $p->office_code],
            ['លេខទូរសព្ទ', 16.3, false, fn ($p) => $p->staff?->phone],
        ];
        if ($candidates) {
            $columns[] = ['កម្រិតវប្បធម៌', 14, false, fn ($p) => $p->education];
        }
        if ($withPapers) {
            $columns[] = ['សម្គាល់', 14, true, fn ($p) => $p->remark];
            foreach (self::PAPERS as $type => $label) {
                $columns[] = [$label, 15, false, fn ($p) => in_array($type, $received($p->election_year, $p->staff_id), true) ? 'យ' : null];
            }
        }
        if ($candidates) {
            $columns[] = ['សភាព', 13, false, fn ($p) => $p->role === CommuneMember::FULL ? 'ពេញសិទ្ធិ' : 'បម្រុង'];
        }

        $rows = [];
        for ($i = 0; $i < max(self::MIN_LINES, $people->count()); $i++) {
            $person = $people->get($i);
            $rows[] = [$i + 1, ...array_map(fn (array $column) => $person === null ? null : $column[3]($person), $columns)];
        }

        return [
            'name' => ($candidates ? '' : 'ភ្នាក់ងារ').$this->shortName($commune),
            'left' => $left,
            'titles' => $candidates
                ? ['បញ្ជីបេក្ខជន', self::COMMITTEE."{$commune} {$district} {$province}"]
                : ['តារាងបញ្ជីឈ្មោះភ្នាក់ងារសម្រាប់ការបោះឆ្នោត និងរាប់សន្លឹកឆ្នោត', "{$commune} {$district} {$province}"],
            'subject' => null,
            'head' => [[['ល.រ', 1, 1], ...array_map(fn (array $column) => [$column[0], 1, 1], $columns)]],
            'widths' => [4.9, ...array_column($columns, 1)],
            'text' => array_keys(array_filter([false, ...array_column($columns, 2)])),
            'rows' => $rows,
            'totals' => [
                ['សរុប', $people->count()],
                ['ស្រី', $people->filter(fn ($p) => $p->staff?->gender === 'female')->count()],
            ],
            'notes' => 0,
            'signs' => [
                [null, 'ថ្ងៃ......................ខែ............ឆ្នាំ............. ព.ស.................', null, false],
                [null, $this->shortName($district).' ថ្ងៃទី..........ខែ........... ឆ្នាំ២០........', null, false],
                ['បានឃើញ និងឯកភាព', self::COMMITTEE.$commune, null, false],
                ['លេខ៖.....................'.$approvalRef, 'ប្រធាន', null, false],
                [self::COMMITTEE.$district, null, null, true],
                ['ប្រធាន', null, null, true],
            ],
        ];
    }

    /**
     * @param  array{commune_id: int|null, district_id: int, commune_ids?: list<int>}  $place
     * @return Collection<int, CommuneMember>
     */
    private function candidates(int $year, array $place): Collection
    {
        return CommuneMember::query()->where('election_year', $year)->where('district_id', $place['district_id'])
            ->when($place['commune_id'], fn ($q, $id) => $q->where('commune_id', $id))
            ->when($place['commune_ids'] ?? [], fn ($q, $ids) => $q->whereIn('commune_id', $ids))
            ->with('staff')
            ->orderByRaw("case when role = 'full' then 0 else 1 end")->orderBy('position')->get();
    }

    /**
     * @param  array{commune_id: int|null, district_id: int, commune_ids?: list<int>}  $place
     * @return Collection<int, PartyAgent>
     */
    private function agents(int $year, array $place): Collection
    {
        return PartyAgent::query()->where('election_year', $year)->where('district_id', $place['district_id'])
            ->when($place['commune_id'], fn ($q, $id) => $q->where('commune_id', $id))
            ->when($place['commune_ids'] ?? [], fn ($q, $ids) => $q->whereIn('commune_id', $ids))
            ->with('staff')
            ->orderByRaw('length(office_code) asc nulls last')->orderBy('office_code')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, covariant CommuneMember|PartyAgent>  $people
     * @return Collection<string, string> the staff records' village names, by code
     */
    private function villages(Collection $people): Collection
    {
        $codes = $people->map(fn ($p) => $p->staff instanceof Staff ? $p->staff->village_code : null)->filter()->unique()->values();

        return $codes->isEmpty() ? collect() : Village::query()->whereIn('code', $codes)->pluck('name_km', 'code');
    }

    /** "សង្កាត់" or "ឃុំ" when every name starts with it, else both. */
    private function communeWord(array $names): string
    {
        foreach (['សង្កាត់', 'ឃុំ'] as $word) {
            if ($names !== [] && collect($names)->every(fn (string $name) => str_starts_with($name, $word))) {
                return $word;
            }
        }

        return 'ឃុំ/សង្កាត់';
    }

    /** The name without the kind of place: ខណ្ឌព្រែកព្នៅ => ព្រែកព្នៅ. */
    private function shortName(string $name): string
    {
        return trim((string) preg_replace('/^(សង្កាត់|ឃុំ|ខណ្ឌ|ស្រុក|ក្រុង)/u', '', $name)) ?: $name;
    }

    /**
     * A sheet name Excel accepts: 31 characters, none of []:*?/\, used once.
     *
     * @param  array<string, true>  $used
     */
    private function sheetName(string $name, array &$used): string
    {
        $clean = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], ' ', $name)) ?: 'Sheet';
        $try = mb_substr($clean, 0, 31);
        for ($n = 2; isset($used[mb_strtolower($try)]); $n++) {
            $try = mb_substr($clean, 0, 26)." ({$n})";
        }
        $used[mb_strtolower($try)] = true;

        return $try;
    }

    /** @param  array<string, mixed>  $sheet */
    private function drawSheet(Writer $writer, Options $options, int $index, array $sheet, string $partyName, ?string $motto): void
    {
        $last = count($sheet['widths']) - 1;
        // Signature areas: the left half and the right half.
        $half = intdiv($last, 2);
        $line = 0;
        $border = new Border(
            new BorderPart(Border::TOP, '000000', Border::WIDTH_THIN), new BorderPart(Border::BOTTOM, '000000', Border::WIDTH_THIN),
            new BorderPart(Border::LEFT, '000000', Border::WIDTH_THIN), new BorderPart(Border::RIGHT, '000000', Border::WIDTH_THIN),
        );
        $style = fn (string $font, int $size, string $align = CellAlignment::CENTER) => (new Style)->setFontName($font)->setFontSize($size)
            ->setCellAlignment($align)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        // A row with text has no height of its own, so Excel fits it when the file
        // is opened. A set height cuts Khmer letters off: Excel makes such rows
        // shorter (but not the text) on a scaled screen, and text may wrap.
        /** @param array<int, Cell> $cells by column, from 0 */
        $add = function (array $cells, float $height = 0) use ($writer, $last, &$line) {
            $row = [];
            for ($c = 0; $c <= $last; $c++) {
                $row[] = $cells[$c] ?? new EmptyCell(null, null);
            }
            $writer->addRow((new Row($row))->setHeight($height));
            $line++;
        };
        $merge = function (int $from, int $to, int $rows = 1) use ($options, $index, &$line) {
            // Called before the row is added, so it is the next one.
            if ($to > $from || $rows > 1) {
                $options->mergeCells($from, $line + 1, $to, $line + $rows, $index);
            }
        };
        // Merged cells don't wrap to fit: a long line is made smaller instead.
        $across = function (string $text, Style $s) use ($add, $merge, $last) {
            $merge(0, $last);
            $add([0 => $this->cell($text, $s->setShouldShrinkToFit())], $text === '' ? 19.5 : 0);
        };

        $across($partyName, $style(self::TITLE_FONT, 16));
        $across((string) $motto, $style(self::TITLE_FONT, 9));
        foreach ($sheet['left'] as $i => $text) {
            $add([0 => $this->cell($text, $style($i === 2 ? self::TEXT_FONT : self::TITLE_FONT, 10, CellAlignment::LEFT))]);
        }
        $across($sheet['titles'][0], $style(self::TITLE_FONT, 13));
        $across($sheet['titles'][1], $sheet['subject'] === null ? $style(self::TEXT_FONT, 11)->setFontBold() : $style(self::TITLE_FONT, 13));
        if ($sheet['subject'] !== null) {
            $across($sheet['subject'], $style(self::TITLE_FONT, 13, CellAlignment::LEFT));
        }

        $headStyle = $style(self::TITLE_FONT, 10)->setShouldWrapText()->setBackgroundColor('F2F2F2')->setBorder($border);
        $taken = [];
        foreach ($sheet['head'] as $r => $headRow) {
            $cells = [];
            $column = 0;
            foreach ($headRow as [$text, $colspan, $rowspan]) {
                while (isset($taken[$r][$column])) {
                    $cells[$column++] = new EmptyCell(null, $headStyle);
                }
                $merge($column, $column + $colspan - 1, $rowspan);
                for ($i = 0; $i < $colspan; $i++) {
                    $cells[$column + $i] = $i === 0 ? $this->cell($text, $headStyle) : new EmptyCell(null, $headStyle);
                    for ($below = 1; $below < $rowspan; $below++) {
                        $taken[$r + $below][$column + $i] = true;
                    }
                }
                $column += $colspan;
            }
            $add($cells);
        }

        $center = $style(self::TEXT_FONT, 11)->setShouldWrapText()->setBorder($border);
        $start = $style(self::TEXT_FONT, 11, CellAlignment::LEFT)->setShouldWrapText()->setBorder($border);
        foreach ($sheet['rows'] as $values) {
            $add(array_map(fn ($value, int $c) => $this->cell($value, in_array($c, $sheet['text'], true) ? $start : $center), $values, array_keys($values)));
        }
        foreach ($sheet['totals'] as [$label, $value]) {
            $add([1 => $this->cell($label, $center), 2 => $this->cell($value, $center)]);
        }

        for ($i = 0; $i < $sheet['notes']; $i++) {
            $across(str_repeat('.', 150), $style(self::TEXT_FONT, 9, CellAlignment::LEFT));
        }
        $add([], 12);
        foreach ($sheet['signs'] as [$leftText, $rightText, $middle, $title]) {
            $sign = $style($title ? self::TITLE_FONT : self::TEXT_FONT, $title ? 10 : 11)->setShouldShrinkToFit();
            if ($middle !== null) {
                $across($middle, $sign);

                continue;
            }
            $merge(0, $half);
            $merge($half + 1, $last);
            $add([0 => $this->cell($leftText, $sign), $half + 1 => $this->cell($rightText, $sign)], ($leftText ?? $rightText ?? '') === '' ? 23.25 : 0);
        }
    }

    /** People's details are always text: Cell::fromValue() would turn "=..." into a formula. */
    private function cell(int|string|null $value, Style $style): Cell
    {
        return match (true) {
            $value === null || $value === '' => new EmptyCell(null, $style),
            is_int($value) => new NumericCell($value, $style),
            default => new StringCell($value, $style),
        };
    }
}
