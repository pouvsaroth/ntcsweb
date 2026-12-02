<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PartyBranch;
use App\Models\PartyUnit;
use App\Models\PartyUnitMember;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Political Party > Party Structure: the HRM staff in each box. A box that
 * repeats per branch (it or a box above it is per branch) keeps its members
 * per party branch, so `party_branch_id` is required there and refused
 * elsewhere. Members with an end date in the past are history: listed when
 * asked for, never on the chart. Uses the party-structure.* permissions.
 */
final class PartyUnitMemberController extends Controller
{
    /** One box's members (one branch's, for a per-branch box), current first. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PartyUnit::class);

        $data = $request->validate([
            'unit_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $unit = PartyUnit::query()->findOrFail($data['unit_id']);

        $members = PartyUnitMember::query()->with(['staff', 'branch'])
            ->where('party_unit_id', $unit->id)
            ->when($unit->isInBranch(), fn ($q) => $q->where('party_branch_id', $data['branch_id'] ?? 0))
            ->get();

        return ApiResponse::success($this->present($this->ordered($members)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PartyUnit::class);

        $member = PartyUnitMember::query()->create($this->validated($request, null));

        return ApiResponse::created($this->present(collect([$member->load(['staff', 'branch'])]))->first());
    }

    public function update(Request $request, PartyUnitMember $partyUnitMember): JsonResponse
    {
        $this->authorize('update', $partyUnitMember->unit);

        $partyUnitMember->update($this->validated($request, $partyUnitMember));

        return ApiResponse::success($this->present(collect([$partyUnitMember->refresh()->load(['staff', 'branch'])]))->first());
    }

    public function destroy(PartyUnitMember $partyUnitMember): JsonResponse
    {
        $this->authorize('delete', $partyUnitMember->unit);

        $partyUnitMember->delete();

        return ApiResponse::noContent();
    }

    /** Every active HRM staff member — party candidates and agents too, unlike the usual staff pickers. */
    public function staffOptions(): JsonResponse
    {
        $this->authorize('viewAny', PartyUnit::class);

        $staff = Staff::query()->active()->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'employee_code'])
            ->map(fn (Staff $s) => ['id' => $s->id, 'name' => $s->fullName(), 'employee_code' => $s->employee_code]);

        return ApiResponse::success($staff);
    }

    /** Every active party branch, for picking whose committee to show. */
    public function branchOptions(): JsonResponse
    {
        $this->authorize('viewAny', PartyUnit::class);

        $branches = PartyBranch::query()->where('is_active', true)->orderBy('level')->orderBy('name')
            ->get(['id', 'code', 'name', 'level'])
            ->map(fn (PartyBranch $b) => ['id' => $b->id, 'code' => $b->code, 'name' => $b->name, 'level' => $b->level]);

        return ApiResponse::success($branches);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PartyUnitMember $member): array
    {
        $data = $request->validate([
            'party_unit_id' => ['required', 'integer', Rule::exists('tenant.party_units', 'id')],
            'party_branch_id' => ['nullable', 'integer', Rule::exists('tenant.party_branches', 'id')],
            'staff_id' => ['required', 'integer', Rule::exists('tenant.staff', 'id')->whereNull('deleted_at')],
            'role' => ['required', Rule::in(PartyUnitMember::ROLES)],
            'title' => ['nullable', 'string', 'max:255'],
            'started_on' => ['nullable', 'date'],
            'ended_on' => ['nullable', 'date', 'after_or_equal:started_on'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ]);

        $unit = PartyUnit::query()->findOrFail($data['party_unit_id']);
        if ($unit->isInBranch() && empty($data['party_branch_id'])) {
            throw ValidationException::withMessages(['party_branch_id' => __('Choose the branch: this box repeats for every party branch.')]);
        }
        if (! $unit->isInBranch()) {
            $data['party_branch_id'] = null;
        }

        // The same person only once at a time in the same box (and branch).
        $ends = $data['ended_on'] ?? null;
        if ($ends === null || $ends >= now()->toDateString()) {
            $twice = PartyUnitMember::query()->current()
                ->where('party_unit_id', $unit->id)
                ->where('staff_id', $data['staff_id'])
                ->where('party_branch_id', $data['party_branch_id'])
                ->when($member !== null, fn ($q) => $q->whereKeyNot($member->id))
                ->exists();
            if ($twice) {
                throw ValidationException::withMessages(['staff_id' => __('This person is already a current member of this box.')]);
            }
        }

        return $data;
    }

    /**
     * Current members first (Head, Deputy, Member, then order and name), then
     * past ones, latest end first.
     *
     * @param  Collection<int, PartyUnitMember>  $members
     * @return Collection<int, PartyUnitMember>
     */
    private function ordered(Collection $members): Collection
    {
        [$current, $past] = $members->partition(fn (PartyUnitMember $m) => $m->isCurrent());

        return $current->sortBy([
            fn ($a, $b) => array_search($a->role, PartyUnitMember::ROLES, true) <=> array_search($b->role, PartyUnitMember::ROLES, true),
            fn ($a, $b) => $a->sort_order <=> $b->sort_order,
            fn ($a, $b) => strcmp($a->staff?->fullName() ?? '', $b->staff?->fullName() ?? ''),
        ])->concat($past->sortByDesc(fn (PartyUnitMember $m) => $m->ended_on?->toDateString()))->values();
    }

    /**
     * @param  Collection<int, PartyUnitMember>  $members
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $members): Collection
    {
        return $members->map(fn (PartyUnitMember $m) => [
            'id' => $m->id,
            'party_unit_id' => $m->party_unit_id,
            'branch' => $m->branch ? ['id' => $m->branch->id, 'code' => $m->branch->code, 'name' => $m->branch->name] : null,
            'staff' => $m->staff ? [
                'id' => $m->staff->id,
                'name' => $m->staff->fullName(),
                'employee_code' => $m->staff->employee_code,
                'phone' => $m->staff->phone,
                'photo_url' => $m->staff->photoUrl(),
            ] : null,
            'role' => $m->role,
            'title' => $m->title,
            'started_on' => $m->started_on?->toDateString(),
            'ended_on' => $m->ended_on?->toDateString(),
            'current' => $m->isCurrent(),
            'sort_order' => $m->sort_order,
            'remark' => $m->remark,
        ])->values();
    }
}
