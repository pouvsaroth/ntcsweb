<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\HandlesPartyPeople;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CommuneMember;
use App\Models\CommuneSeat;
use App\Models\Position;
use App\Models\Staff;
use App\Services\Party\CommuneMemberImport;
use App\Services\Party\CommuneMemberLists;
use App\Services\Party\PartyPapers;
use App\Services\Party\PartyPeople;
use App\Support\Authorization\Permissions;
use App\Support\Geography\PlaceMatcher;
use App\Support\Geography\Places;
use App\Support\Query\ApiQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Political Party > Candidates & Agents, Candidates: each commune's full
 * (ពេញសិទ្ធិ) and reserve (បម្រុង) candidates for an election year. Each
 * is picked from HRM staff, or added here as a new person, who is then
 * kept in HRM staff under a Candidate position (see PartyPeople). Their
 * name, gender, birth date, ID card, phone and photo come from the staff
 * record; village, member date, voting office and education are the list's own. A staff member is on one
 * commune's list per year. The full count is compared with the commune's
 * council seats (Election offices) as a warning only.
 */
final class CommuneMemberController extends Controller
{
    use HandlesPartyPeople;

    public function __construct(
        private readonly CommuneMemberLists $lists,
        private readonly PartyPeople $people,
        private readonly PartyPapers $papers,
        private readonly CommuneMemberImport $import,
    ) {}

    /** Election years that have candidates or agents, newest first. */
    public function years(): JsonResponse
    {
        $this->authorize('viewAny', CommuneMember::class);

        return ApiResponse::success($this->electionYears());
    }

    /** The members (commune by commune, full before reserve, in order), with the pick's counts and seats in meta.summary. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CommuneMember::class);
        $year = $this->year($request);
        $request->validate([
            'role' => ['nullable', Rule::in(CommuneMember::ROLES)],
            'papers' => ['nullable', Rule::in(PartyPapers::FILTERS)],
        ]);

        $query = $this->scoped(CommuneMember::query()->where('commune_members.election_year', $year), $request)
            ->when($request->filled('role'), fn (Builder $q) => $q->where('role', $request->string('role')->toString()))
            ->when($request->filled('papers'), fn (Builder $q) => $this->papers->filter($q, $request->string('papers')->toString()))
            ->when($request->filled('search'), fn (Builder $q) => $this->searchPeople($q, (string) $request->input('search')))
            ->with('staff.position')
            ->orderBy('province_id')->orderBy('district_id')->orderBy('commune_id')
            ->orderByRaw("case when role = 'full' then 0 else 1 end")->orderBy('position');

        $page = ApiQuery::for($query, $request)->paginate();
        $page->setCollection($this->present($page->getCollection()));

        $counts = $this->scoped(CommuneMember::query()->where('election_year', $year), $request)
            ->selectRaw("count(*) filter (where role = 'full') as full, count(*) filter (where role = 'reserve') as reserve, count(distinct commune_id) as communes")
            ->toBase()->first();
        $seats = $this->scoped(CommuneSeat::query()->where('election_year', $year), $request);

        return ApiResponse::success($page, meta: ['summary' => [
            'election_year' => $year,
            'place' => $this->pickedPlace($request),
            'full' => (int) $counts->full,
            'reserve' => (int) $counts->reserve,
            'communes' => (int) $counts->communes,
            'seats' => (int) (clone $seats)->sum('seats'),
            'communes_with_seats' => (clone $seats)->count(),
        ]]);
    }

    /**
     * Active staff to pick from, and the commune list each is already on in
     * the year (a staff member is on one list per year).
     */
    public function staffOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->hasPermission(Permissions::COMMUNE_MEMBERS_CREATE) || $user?->hasPermission(Permissions::COMMUNE_MEMBERS_UPDATE), 403);
        $year = $this->year($request);

        return ApiResponse::success($this->pickableStaff(CommuneMember::class, $year));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', CommuneMember::class);

        [$member, $password] = $this->saving(function () use ($request) {
            $person = $this->validatedPerson($request, null);
            $data = $this->validated($request, null, $person !== null);
            $password = null;
            if ($person !== null) {
                [$staff, $password] = $this->people->create(Position::PARTY_CANDIDATE, $person['details'], $person['create_login']);
                $data['staff_id'] = $staff->id;
            }

            return [$this->lists->place(new CommuneMember, $data), $password];
        });

        return ApiResponse::success($this->present(collect([$member->load('staff.position')]))->first(), meta: $this->passwordMeta($password), status: Response::HTTP_CREATED);
    }

    public function update(Request $request, CommuneMember $communeMember): JsonResponse
    {
        $this->authorize('update', $communeMember);

        [$member, $password] = $this->saving(function () use ($request, $communeMember) {
            $person = $this->validatedPerson($request, $communeMember);
            $data = $this->validated($request, $communeMember, false);
            $password = $person === null ? null
                : $this->people->update($communeMember->staff, $person['details'], $person['create_login']);

            [$oldYear, $oldStaffId] = [$communeMember->election_year, $communeMember->staff_id];
            $saved = $this->lists->place($communeMember, $data);
            $this->papers->follow($oldYear, $oldStaffId, $data['election_year'], $data['staff_id']);

            return [$saved, $password];
        });

        return ApiResponse::success($this->present(collect([$member->load('staff.position')]))->first(), meta: $this->passwordMeta($password));
    }

    public function destroy(CommuneMember $communeMember): JsonResponse
    {
        $this->authorize('delete', $communeMember);

        DB::connection('tenant')->transaction(function () use ($communeMember) {
            $communeMember->delete();
            $this->papers->release($communeMember->election_year, $communeMember->staff_id);
            $this->lists->renumber($communeMember->election_year, $communeMember->commune_id, $communeMember->role);
        });

        return ApiResponse::noContent();
    }

    /** The empty Excel template in the user's language. */
    public function template(): Response
    {
        $this->authorize('viewAny', CommuneMember::class);

        return response($this->import->template(app()->getLocale()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="commune-members-template.xlsx"',
        ]);
    }

    /** What an Excel file of candidates, agents and seats would save. */
    public function previewImport(Request $request): JsonResponse
    {
        $data = $this->validatedImport($request, []);

        return ApiResponse::success([
            ...$this->import->preview($data['file']->getRealPath(), (int) $data['election_year']),
            'can_save_seats' => $this->canSaveSeats($request),
        ]);
    }

    /** Save a previewed file with each row's chosen person; nothing is saved when there is a problem. */
    public function import(Request $request): JsonResponse
    {
        $data = $this->validatedImport($request, [
            'token' => ['required', 'string', 'size:64'],
            // JSON, as it comes with a file: one value per row (too many for form fields).
            'choices' => ['nullable', 'json', 'max:500000'],
            'save_seats' => ['sometimes', 'boolean'],
        ]);
        $saveSeats = $request->boolean('save_seats');
        abort_if($saveSeats && ! $this->canSaveSeats($request), 403);
        $choices = json_decode($data['choices'] ?? '{}', true);

        return ApiResponse::success($this->import->run(
            $data['file']->getRealPath(),
            (int) $data['election_year'],
            $data['token'],
            array_filter(is_array($choices) ? $choices : [], 'is_string'),
            $saveSeats,
        ));
    }

    /**
     * @param  array<string, list<string>>  $more
     * @return array<string, mixed>
     */
    private function validatedImport(Request $request, array $more): array
    {
        $user = $request->user();
        abort_unless($user?->hasPermission(Permissions::COMMUNE_MEMBERS_CREATE) && $user->hasPermission(Permissions::COMMUNE_MEMBERS_UPDATE), 403);

        return $request->validate([
            'election_year' => ['required', 'integer', 'between:1993,2100'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
            ...$more,
        ]);
    }

    /** Council seats belong to Election offices: the same permissions as importing them there. */
    private function canSaveSeats(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && $user->hasPermission(Permissions::ELECTION_OFFICES_CREATE) && $user->hasPermission(Permissions::ELECTION_OFFICES_UPDATE);
    }

    /**
     * The row itself. `staff_id` is 0 for a new person (filled in once they are saved).
     *
     * @return array{election_year: int, province_id: int, district_id: int, commune_id: int, staff_id: int, role: string, position: int|null, address: string|null, office_code: string|null, education: string|null, remark: string|null}
     */
    private function validated(Request $request, ?CommuneMember $member, bool $newPerson): array
    {
        $data = $request->validate([
            'election_year' => ['required', 'integer', 'between:1993,2100'],
            'commune_id' => ['required', 'integer'],
            ...($newPerson ? [] : ['staff_id' => ['required', 'integer', Rule::exists('tenant.staff', 'id')->whereNull('deleted_at')]]),
            'role' => ['required', Rule::in(CommuneMember::ROLES)],
            'position' => ['nullable', 'integer', 'min:1', 'max:999'],
            ...$this->livingRules(),
            'office_code' => ['nullable', 'string', 'max:20'],
            'education' => ['nullable', 'string', 'max:255'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ]);

        return [
            ...$this->placement(CommuneMember::class, $data, $member),
            'role' => $data['role'],
            'position' => isset($data['position']) ? (int) $data['position'] : null,
            ...$this->living($data),
            'office_code' => $data['office_code'] ?? null,
            'education' => $data['education'] ?? null,
            'remark' => $data['remark'] ?? null,
        ];
    }

    /**
     * Each member with their staff details and places (looked up once for the list).
     *
     * @param  Collection<int, CommuneMember>  $members
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $members): Collection
    {
        $names = Places::namer($members);
        $villages = $this->villagesOf($members);
        $papers = $this->papers->received($members);
        $places = new PlaceMatcher;

        return $members->map(function (CommuneMember $m) use ($names, $villages, $papers, $places) {
            return [
                'id' => $m->id,
                'election_year' => $m->election_year,
                ...$names($m),
                'role' => $m->role,
                'position' => $m->position,
                ...$this->livingOf($m, $places),
                'office_code' => $m->office_code,
                'education' => $m->education,
                'remark' => $m->remark,
                'papers' => $papers($m->election_year, $m->staff_id),
                'staff' => $this->personOf($m->staff, $villages),
            ];
        });
    }
}
