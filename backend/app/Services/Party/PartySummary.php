<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\Commune;
use App\Models\CommuneMember;
use App\Models\CommuneSeat;
use App\Models\PartyAgent;
use App\Support\Geography\Places;
use Illuminate\Database\Eloquent\Builder;

/**
 * Political Party > Candidates & Agents, Summary: seats, full and reserve
 * candidates, agents (and the women in each) and missing full candidates
 * for an election year. One row per place under the pick: provinces, then a
 * province's districts, then a district's communes. Also the candidates and
 * agents by province, district and commune at once (Political Party > Dashboard).
 */
final class PartySummary
{
    private const COUNTS = ['seats', 'full', 'full_women', 'reserve', 'reserve_women', 'agents', 'agents_women', 'shortage'];

    private const PEOPLE = ['full', 'full_women', 'reserve', 'reserve_women', 'agents', 'agents_women'];

    /**
     * Places with no seats, candidates or agents are left out, except a
     * picked district's communes (all are listed).
     *
     * @param  array{province_id?: int|null, district_id?: int|null, commune_id?: int|null, commune_ids?: list<int>}  $picked  commune_ids: only these communes (none = all)
     * @return array{level: string, rows: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function build(int $year, array $picked): array
    {
        $level = match (true) {
            ! empty($picked['commune_id']), ! empty($picked['district_id']) => 'commune',
            ! empty($picked['province_id']) => 'district',
            default => 'province',
        };

        // Counted commune by commune first: one with too many candidates must not hide another's shortage.
        $communes = [];
        $add = function ($row, array $counts) use (&$communes) {
            $communes[$row->commune_id] ??= [
                'province_id' => (int) $row->province_id, 'district_id' => (int) $row->district_id, 'commune_id' => (int) $row->commune_id,
                ...array_fill_keys(self::COUNTS, 0),
            ];
            foreach ($counts as $key => $value) {
                $communes[$row->commune_id][$key] += (int) $value;
            }
        };

        if ($level === 'commune') {
            $all = Commune::query()->with('district:id,province_id')
                ->when(! empty($picked['commune_id']), fn (Builder $q) => $q->whereKey($picked['commune_id']))
                ->when(! empty($picked['commune_ids']), fn (Builder $q) => $q->whereKey($picked['commune_ids']))
                ->when(! empty($picked['district_id']), fn (Builder $q) => $q->where('district_id', $picked['district_id']))
                ->when(! empty($picked['province_id']), fn (Builder $q) => $q->whereHas('district', fn (Builder $d) => $d->where('province_id', $picked['province_id'])))
                ->get(['id', 'district_id']);
            foreach ($all as $commune) {
                $add((object) ['province_id' => $commune->district->province_id, 'district_id' => $commune->district_id, 'commune_id' => $commune->id], []);
            }
        }

        foreach ($this->scoped(CommuneSeat::query(), $year, $picked)->toBase()->get(['province_id', 'district_id', 'commune_id', 'seats']) as $row) {
            $add($row, ['seats' => $row->seats]);
        }
        foreach ($this->people($year, $picked) as [$row, $counts]) {
            $add($row, $counts);
        }

        $rows = [];
        $totals = array_fill_keys(self::COUNTS, 0);
        foreach ($communes as $commune) {
            $commune['shortage'] = max(0, $commune['seats'] - $commune['full']);
            $id = $commune["{$level}_id"];
            $rows[$id] ??= ["{$level}_id" => $id, ...array_fill_keys(self::COUNTS, 0)];
            foreach (self::COUNTS as $key) {
                $rows[$id][$key] += $commune[$key];
                $totals[$key] += $commune[$key];
            }
        }
        ksort($rows);

        $names = Places::namer(collect($rows));

        return [
            'level' => $level,
            'rows' => array_values(array_map(fn (array $row) => [
                'place' => $names($row)[$level],
                ...array_intersect_key($row, $totals),
            ], $rows)),
            'totals' => $totals,
        ];
    }

    /**
     * Candidates and agents in the pick, by province, by district and by
     * commune: only places with someone, most people first. Someone who is
     * both a candidate and an agent counts once in each.
     *
     * @param  array{province_id?: int|null, district_id?: int|null, commune_id?: int|null}  $picked
     * @return array{totals: array<string, int>, levels: array<string, list<array<string, mixed>>>}
     */
    public function charts(int $year, array $picked): array
    {
        $zero = array_fill_keys(self::PEOPLE, 0);
        $totals = $zero;
        $levels = ['province' => [], 'district' => [], 'commune' => []];
        foreach ($this->people($year, $picked) as [$row, $counts]) {
            $ids = ['province_id' => (int) $row->province_id, 'district_id' => (int) $row->district_id, 'commune_id' => (int) $row->commune_id];
            foreach (array_keys($levels) as $depth => $level) {
                // A place and every level above it.
                $levels[$level][$ids["{$level}_id"]] ??= [...array_slice($ids, 0, $depth + 1, true), ...$zero];
                foreach ($counts as $key => $value) {
                    $levels[$level][$ids["{$level}_id"]][$key] += (int) $value;
                }
            }
            foreach ($counts as $key => $value) {
                $totals[$key] += (int) $value;
            }
        }

        // The communes point at every place there is.
        $names = Places::namer(collect($levels['commune'])->values());
        $people = fn (array $row) => $row['full'] + $row['reserve'] + $row['agents'];
        foreach ($levels as $level => $rows) {
            usort($rows, fn (array $a, array $b) => [$people($b), $a["{$level}_id"]] <=> [$people($a), $b["{$level}_id"]]);
            $levels[$level] = array_map(function (array $row) use ($names, $level, $zero) {
                $places = $names($row);

                return [
                    'place' => $places[$level],
                    'within' => array_values(array_filter(match ($level) {
                        'commune' => [$places['district'], $places['province']],
                        'district' => [$places['province']],
                        default => [],
                    })),
                    ...array_intersect_key($row, $zero),
                ];
            }, $rows);
        }

        return ['totals' => $totals, 'levels' => $levels];
    }

    /**
     * The candidates and agents of each commune in the pick.
     *
     * @param  array<string, int|list<int>|null>  $picked
     * @return list<array{0: object, 1: array<string, int>}> [the commune's place ids, its counts]: one for its candidates, one for its agents
     */
    private function people(int $year, array $picked): array
    {
        $members = $this->scoped(CommuneMember::query(), $year, $picked)->join('staff', 'staff.id', '=', 'commune_members.staff_id')
            ->selectRaw("province_id, district_id, commune_id,
                count(*) filter (where role = 'full') as full_count, count(*) filter (where role = 'full' and gender = 'female') as full_women,
                count(*) filter (where role = 'reserve') as reserve_count, count(*) filter (where role = 'reserve' and gender = 'female') as reserve_women")
            ->groupBy('province_id', 'district_id', 'commune_id')->toBase()->get()
            ->map(fn ($row) => [$row, ['full' => $row->full_count, 'full_women' => $row->full_women, 'reserve' => $row->reserve_count, 'reserve_women' => $row->reserve_women]]);
        $agents = $this->scoped(PartyAgent::query(), $year, $picked)->join('staff', 'staff.id', '=', 'party_agents.staff_id')
            ->selectRaw("province_id, district_id, commune_id, count(*) as agents, count(*) filter (where gender = 'female') as agents_women")
            ->groupBy('province_id', 'district_id', 'commune_id')->toBase()->get()
            ->map(fn ($row) => [$row, ['agents' => $row->agents, 'agents_women' => $row->agents_women]]);

        return [...$members, ...$agents];
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, int|list<int>|null>  $picked
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>
     */
    private function scoped(Builder $query, int $year, array $picked): Builder
    {
        $table = $query->getModel()->getTable();
        $query->where("{$table}.election_year", $year);
        foreach (['province_id', 'district_id', 'commune_id'] as $key) {
            if (! empty($picked[$key])) {
                $query->where("{$table}.{$key}", $picked[$key]);
            }
        }
        if (! empty($picked['commune_ids'])) {
            $query->whereIn("{$table}.commune_id", $picked['commune_ids']);
        }

        return $query;
    }
}
