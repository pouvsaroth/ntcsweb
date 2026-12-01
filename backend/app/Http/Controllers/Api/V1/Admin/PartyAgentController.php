<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\HandlesPartyPeople;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PartyAgent;
use App\Models\Position;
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
 * Political Party > Candidates & Agents, Agents: the party's polling and
 * counting agents by commune and election office, per election year. Each
 * is picked from HRM staff (a candidate too), or added here as a new person
 * kept in HRM staff under an Agent position (see PartyPeople).
 */
final class PartyAgentController extends Controller
{
    use HandlesPartyPeople;

    public function __construct(
        private readonly PartyPeople $people,
        private readonly PartyPapers $papers,
    ) {}

    /** Election years that have candidates or agents, newest first. */
    public function years(): JsonResponse
    {
        $this->authorize('viewAny', PartyAgent::class);

        return ApiResponse::success($this->electionYears());
    }

    /** The agents (commune by commune, in office order), with the pick's counts in meta.summary. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PartyAgent::class);
        $year = $this->year($request);
        $request->validate(['papers' => ['nullable', Rule::in(PartyPapers::FILTERS)]]);

        $query = $this->scoped(PartyAgent::query()->where('party_agents.election_year', $year), $request)
            ->when($request->filled('papers'), fn (Builder $q) => $this->papers->filter($q, $request->string('papers')->toString()))
            ->when($request->filled('search'), fn (Builder $q) => $this->searchPeople($q, (string) $request->input('search')))
            ->with('staff.position')
            ->orderBy('province_id')->orderBy('district_id')->orderBy('commune_id')
            // Office numbers are text: 999 before 2125, none last.
            ->orderByRaw('length(office_code) asc nulls last')->orderBy('office_code')->orderBy('id');

        $page = ApiQuery::for($query, $request)->paginate();
        $page->setCollection($this->present($page->getCollection()));

        $all = fn () => $this->scoped(PartyAgent::query()->where('election_year', $year), $request);
        $counts = $all()
            ->selectRaw('count(*) as total, count(distinct commune_id) as communes, count(distinct (commune_id, office_code)) filter (where office_code is not null) as offices')
            ->toBase()->first();

        return ApiResponse::success($page, meta: ['summary' => [
            'election_year' => $year,
            'place' => $this->pickedPlace($request),
            'total' => (int) $counts->total,
            'women' => $all()->whereHas('staff', fn (Builder $q) => $q->where('gender', 'female'))->count(),
            'offices' => (int) $counts->offices,
            'communes' => (int) $counts->communes,
        ]]);
    }

    /** Working staff to pick from, and the commune each is already an agent in this year. */
    public function staffOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->hasPermission(Permissions::COMMUNE_MEMBERS_CREATE) || $user?->hasPermission(Permissions::COMMUNE_MEMBERS_UPDATE), 403);

        return ApiResponse::success($this->pickableStaff(PartyAgent::class, $this->year($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PartyAgent::class);

        [$agent, $password] = $this->saving(function () use ($request) {
            $person = $this->validatedPerson($request, null);
            $data = $this->validated($request, null, $person !== null);
            $password = null;
            if ($person !== null) {
                [$staff, $password] = $this->people->create(Position::PARTY_AGENT, $person['details'], $person['create_login']);
                $data['staff_id'] = $staff->id;
            }

            return [PartyAgent::query()->create($data), $password];
        });

        return ApiResponse::success($this->present(collect([$agent->load('staff.position')]))->first(), meta: $this->passwordMeta($password), status: Response::HTTP_CREATED);
    }

    public function update(Request $request, PartyAgent $partyAgent): JsonResponse
    {
        $this->authorize('update', $partyAgent);

        $password = $this->saving(function () use ($request, $partyAgent) {
            $person = $this->validatedPerson($request, $partyAgent);
            $data = $this->validated($request, $partyAgent, false);
            $password = $person === null ? null
                : $this->people->update($partyAgent->staff, $person['details'], $person['create_login']);

            [$oldYear, $oldStaffId] = [$partyAgent->election_year, $partyAgent->staff_id];
            $partyAgent->update($data);
            $this->papers->follow($oldYear, $oldStaffId, $data['election_year'], $data['staff_id']);

            return $password;
        });

        return ApiResponse::success($this->present(collect([$partyAgent->load('staff.position')]))->first(), meta: $this->passwordMeta($password));
    }

    public function destroy(PartyAgent $partyAgent): JsonResponse
    {
        $this->authorize('delete', $partyAgent);

        DB::connection('tenant')->transaction(function () use ($partyAgent) {
            $partyAgent->delete();
            $this->papers->release($partyAgent->election_year, $partyAgent->staff_id);
        });

        return ApiResponse::noContent();
    }

    /** @return array<string, mixed> the row itself; see placement() */
    private function validated(Request $request, ?PartyAgent $agent, bool $newPerson): array
    {
        $data = $request->validate([
            'election_year' => ['required', 'integer', 'between:1993,2100'],
            'commune_id' => ['required', 'integer'],
            ...($newPerson ? [] : ['staff_id' => ['required', 'integer', Rule::exists('tenant.staff', 'id')->whereNull('deleted_at')]]),
            ...$this->livingRules(),
            'office_code' => ['nullable', 'string', 'max:20'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ]);

        return [
            ...$this->placement(PartyAgent::class, $data, $agent),
            ...$this->living($data),
            'office_code' => $data['office_code'] ?? null,
            'remark' => $data['remark'] ?? null,
        ];
    }

    /**
     * @param  Collection<int, PartyAgent>  $agents
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $agents): Collection
    {
        $names = Places::namer($agents);
        $villages = $this->villagesOf($agents);
        $papers = $this->papers->received($agents);
        $places = new PlaceMatcher;

        return $agents->map(fn (PartyAgent $a) => [
            'id' => $a->id,
            'election_year' => $a->election_year,
            ...$names($a),
            ...$this->livingOf($a, $places),
            'office_code' => $a->office_code,
            'remark' => $a->remark,
            'papers' => $papers($a->election_year, $a->staff_id),
            'staff' => $this->personOf($a->staff, $villages),
        ]);
    }
}
