<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PartyUnit;
use App\Models\PartyUnitMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Political Party > Party Structure: the boxes of the party's chart, sent
 * flat (parent_id + sort_order) — the page builds the tree. `per_branch`
 * comes back as stored and as `in_branch` (the box or a box above it is
 * per branch), which is what repeats it for every party branch.
 *
 * `sample` fills an empty structure with the party's chart (Annex 4) as a
 * starting point; every box can then be renamed, moved or deleted.
 */
final class PartyUnitController extends Controller
{
    /** With `branch_id`: boxes that repeat per branch list that branch's members (for the chart). */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PartyUnit::class);

        $branchId = $request->integer('branch_id') ?: null;

        return ApiResponse::success($this->present($branchId));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PartyUnit::class);

        $unit = PartyUnit::query()->create($this->validated($request, null));

        return ApiResponse::created(['id' => $unit->id, 'units' => $this->present()]);
    }

    public function update(Request $request, PartyUnit $partyUnit): JsonResponse
    {
        $this->authorize('update', $partyUnit);

        $partyUnit->update($this->validated($request, $partyUnit));

        return ApiResponse::success(['id' => $partyUnit->id, 'units' => $this->present()]);
    }

    public function destroy(PartyUnit $partyUnit): JsonResponse
    {
        $this->authorize('delete', $partyUnit);

        if ($partyUnit->children()->exists()) {
            throw ValidationException::withMessages(['unit' => __('Move or delete the boxes under this box first.')]);
        }
        if ($partyUnit->members()->exists()) {
            throw ValidationException::withMessages(['unit' => __('Remove the members of this box first (past members too).')]);
        }

        $partyUnit->delete();

        return ApiResponse::noContent();
    }

    /** Fills an empty structure with the party's chart (Annex 4). Refused once any box exists. */
    public function sample(): JsonResponse
    {
        $this->authorize('create', PartyUnit::class);

        if (PartyUnit::query()->exists()) {
            throw ValidationException::withMessages(['unit' => __('The structure already has boxes.')]);
        }

        DB::connection('tenant')->transaction(function () {
            $add = function (?PartyUnit $parent, int $order, string $km, string $en, string $kind, string $placement = 'below', bool $perBranch = false): PartyUnit {
                return PartyUnit::query()->create([
                    'parent_id' => $parent?->id, 'sort_order' => $order, 'name_km' => $km, 'name_en' => $en,
                    'kind' => $kind, 'placement' => $placement, 'per_branch' => $perBranch,
                ]);
            };

            $congress = $add(null, 1, 'សមាជ', 'Congress', 'body');
            $president = $add($congress, 1, 'ប្រធាន', 'President', 'person');
            $add($president, 1, 'ឧត្តមប្រឹក្សាជាន់ខ្ពស់', 'Senior Supreme Advisor', 'person', 'side');
            $secretariat = $add($president, 2, 'អគ្គលេខាធិការប្រតិបត្តិ', 'Executive Secretariat General', 'body');
            $vice = $add($president, 3, 'អនុប្រធាន', 'Vice President', 'person');
            $council = $add($vice, 1, 'ក្រុមប្រឹក្សាជាតិ', 'National Council', 'body');
            $add($vice, 2, 'អគ្គហេរញ្ញិក', 'Treasurer General', 'person');
            $steering = $add($council, 1, 'គណៈកម្មាធិការនាយក', 'Steering Committee', 'body');
            $add($steering, 1, 'ក្រុមការងារបោះឆ្នោត', 'Election Working Group', 'group');

            $add($secretariat, 1, 'គណៈកម្មាធិការប្រតិបត្តិរាជធានី ខេត្ត ក្រុង ស្រុក ខណ្ឌ / គណៈកម្មាធិការប្រតិបត្តិឃុំ សង្កាត់', 'Capital, province, municipality, district, khan / commune, sangkat executive committees', 'body', 'below', true);
            $departments = [
                ['នាយកដ្ឋានរដ្ឋបាល ផែនការ-ហិរញ្ញវត្ថុ', 'Administration, Planning and Finance Department'],
                ['នាយកដ្ឋានទំនាក់ទំនងសាធារណៈ', 'Public Relations Department'],
                ['នាយកដ្ឋានកិច្ចការមូលដ្ឋាន', 'Grassroots Affairs Department'],
                ['នាយកដ្ឋានអប់រំ បណ្តុះបណ្តាល ផ្សព្វផ្សាយ នយោបាយ', 'Education, Training, Propaganda and Policy Department'],
                ['នាយកដ្ឋានវប្បធម៌ និងសាសនា', 'Culture and Religion Department'],
                ['នាយកដ្ឋានកិច្ចការយុវជន', 'Youth Affairs Department'],
            ];
            foreach ($departments as $i => [$km, $en]) {
                $add($secretariat, $i + 2, $km, $en, 'department');
            }
        });

        return ApiResponse::created($this->present());
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PartyUnit $unit): array
    {
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('tenant.party_units', 'id')],
            'name_km' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::in(PartyUnit::KINDS)],
            'placement' => ['required', Rule::in(PartyUnit::PLACEMENTS)],
            'per_branch' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ]);

        // A box can't sit under itself or under one of its own boxes.
        if ($unit !== null && isset($data['parent_id'])) {
            $parents = PartyUnit::query()->pluck('parent_id', 'id');
            for ($id = (int) $data['parent_id']; $id !== 0; $id = (int) ($parents[$id] ?? 0)) {
                if ($id === $unit->id) {
                    throw ValidationException::withMessages(['parent_id' => __('A box cannot be placed under itself or a box under it.')]);
                }
            }
        }

        // The top of the chart has nothing to sit beside.
        if (($data['parent_id'] ?? null) === null) {
            $data['placement'] = 'below';
        }

        // Members are kept per branch only inside a per-branch box: a box (or a box under it)
        // with members can't move into or out of one, or they'd lose or lack their branch.
        if ($unit !== null) {
            $parent = isset($data['parent_id']) ? PartyUnit::query()->find($data['parent_id']) : null;
            $willBeInBranch = (bool) ($data['per_branch'] ?? $unit->per_branch) || ($parent?->isInBranch() ?? false);
            if ($willBeInBranch !== $unit->isInBranch() && PartyUnitMember::query()->whereIn('party_unit_id', $this->withBoxesUnder($unit))->exists()) {
                throw ValidationException::withMessages(['per_branch' => __('This box or a box under it has members: remove them before changing Per branch or moving it.')]);
            }
        }

        return $data;
    }

    /** @return list<int> the box and every box under it */
    private function withBoxesUnder(PartyUnit $unit): array
    {
        $children = PartyUnit::query()->get(['id', 'parent_id'])->groupBy('parent_id');
        $ids = [];
        $stack = [$unit->id];
        while ($stack !== []) {
            $id = array_pop($stack);
            $ids[] = $id;
            foreach ($children->get($id, collect()) as $child) {
                $stack[] = $child->id;
            }
        }

        return $ids;
    }

    /** @return list<array<string, mixed>> */
    private function present(?int $branchId = null): array
    {
        $units = PartyUnit::query()->orderBy('sort_order')->orderBy('id')->get();
        $byId = $units->keyBy('id');

        $inBranch = function (PartyUnit $unit) use ($byId): bool {
            for ($u = $unit; $u !== null; $u = $u->parent_id !== null ? $byId->get($u->parent_id) : null) {
                if ($u->per_branch) {
                    return true;
                }
            }

            return false;
        };

        // Current members: names for a box that is not per branch; for a per-branch box, how many branches have someone.
        $members = PartyUnitMember::query()->current()->with('staff:id,first_name,last_name,deleted_at')->get()->groupBy('party_unit_id');
        $roleOrder = array_flip(PartyUnitMember::ROLES);
        $names = fn (PartyUnit $u, ?int $branch = null) => $members->get($u->id, collect())
            ->when($branch !== null, fn ($rows) => $rows->where('party_branch_id', $branch))
            ->sortBy([fn ($a, $b) => $roleOrder[$a->role] <=> $roleOrder[$b->role], fn ($a, $b) => $a->sort_order <=> $b->sort_order])
            ->map(fn (PartyUnitMember $m) => ['name' => $m->staff?->fullName() ?? '', 'role' => $m->role, 'title' => $m->title])
            ->values()->all();

        return $units->map(fn (PartyUnit $u) => [
            'id' => $u->id,
            'parent_id' => $u->parent_id,
            'name_km' => $u->name_km,
            'name_en' => $u->name_en,
            'kind' => $u->kind,
            'placement' => $u->placement,
            'per_branch' => $u->per_branch,
            'in_branch' => $inBranch($u),
            'members' => $inBranch($u) ? ($branchId !== null ? $names($u, $branchId) : []) : $names($u),
            'member_count' => $members->get($u->id, collect())->count(),
            'branch_count' => $inBranch($u) ? $members->get($u->id, collect())->pluck('party_branch_id')->filter()->unique()->count() : 0,
            'sort_order' => $u->sort_order,
            'remark' => $u->remark,
        ])->values()->all();
    }
}
