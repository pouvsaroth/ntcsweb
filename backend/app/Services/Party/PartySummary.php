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
 * province's districts, then a district's communes.
 */
final class PartySummary
{
    private const COUNTS = ['seats', 'full', 'full_women', 'reserve', 'reserve_women', 'agents', 'agents_women', 'shortage'];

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
        $members = $this->scoped(CommuneMember::query(), $year, $picked)->join('staff', 'staff.id', '=', 'commune_members.staff_id')
            ->selectRaw("province_id, district_id, commune_id,
                count(*) filter (where role = 'full') as full_count, count(*) filter (where role = 'full' and gender = 'female') as full_women,
                count(*) filter (where role = 'reserve') as reserve_count, count(*) filter (where role = 'reserve' and gender = 'female') as reserve_women")
            ->groupBy('province_id', 'district_id', 'commune_id')->toBase()->get();
        foreach ($members as $row) {
            $add($row, ['full' => $row->full_count, 'full_women' => $row->full_women, 'reserve' => $row->reserve_count, 'reserve_women' => $row->reserve_women]);
        }
        $agents = $this->scoped(PartyAgent::query(), $year, $picked)->join('staff', 'staff.id', '=', 'party_agents.staff_id')
            ->selectRaw("province_id, district_id, commune_id, count(*) as agents, count(*) filter (where gender = 'female') as agents_women")
            ->groupBy('province_id', 'district_id', 'commune_id')->toBase()->get();
        foreach ($agents as $row) {
            $add($row, ['agents' => $row->agents, 'agents_women' => $row->agents_women]);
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
