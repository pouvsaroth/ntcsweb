<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Concerns;

use App\Models\CommuneMember;
use App\Models\PartyAgent;
use App\Models\Staff;
use App\Models\Village;
use App\Rules\UniqueAccountIdentity;
use App\Support\Geography\PlaceMatcher;
use App\Support\Geography\Places;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Political Party > Candidates & Agents: what the Candidates and Agents
 * lists share. Both put an HRM staff member (an employee, or a party person
 * added here, see PartyPeople) at a commune for an election year, once per
 * list and year; someone can be on both lists.
 */
trait HandlesPartyPeople
{
    private const PLACE_FILTERS = ['province_id', 'district_id', 'commune_id'];

    /** Staff fields of a new person (and of a party person being edited). */
    private const PERSON_FIELDS = ['first_name', 'last_name', 'gender', 'date_of_birth', 'national_id', 'phone'];

    /** @return Collection<int, int> the election years with candidates or agents, newest first */
    private function electionYears(): Collection
    {
        return CommuneMember::query()->distinct()->pluck('election_year')
            ->merge(PartyAgent::query()->distinct()->pluck('election_year'))
            ->unique()->sortDesc()->values();
    }

    /** The year asked for, else the newest year with candidates or agents, else this year. */
    private function year(Request $request): int
    {
        $request->validate(['election_year' => ['nullable', 'integer', 'between:1993,2100']]);
        if ($request->filled('election_year')) {
            return $request->integer('election_year');
        }

        return (int) ($this->electionYears()->first() ?? now()->year);
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function scoped(Builder $query, Request $request): Builder
    {
        $table = $query->getModel()->getTable();
        foreach (self::PLACE_FILTERS as $key) {
            if ($request->filled($key)) {
                $query->where("{$table}.{$key}", $request->integer($key));
            }
        }

        return $query;
    }

    /**
     * By name, employee code, phone, ID card or election office. A full name
     * is found with or without spaces and with either part first: Khmer names
     * are often typed as one word, and pasted ones can hide invisible spaces.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function searchPeople(Builder $query, string $search): void
    {
        $like = fn (string $text) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $text).'%';
        $term = $like(trim($search));
        $name = (string) preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $search);
        $joined = fn (string $first, string $second) => "regexp_replace(concat({$first}, {$second}), '[\\s\\u00A0\\u200B-\\u200D\\uFEFF]+', '', 'g') ilike ?";
        $query->where(fn (Builder $any) => $any->whereHas('staff', fn (Builder $s) => $s->where(fn (Builder $w) => $w
            ->where('first_name', 'ilike', $term)->orWhere('last_name', 'ilike', $term)
            ->orWhere('other_name', 'ilike', $term)->orWhere('employee_code', 'ilike', $term)
            ->orWhere('phone', 'ilike', $term)->orWhere('national_id', 'ilike', $term)
            ->when($name !== '', fn (Builder $n) => $n
                ->orWhereRaw($joined('first_name', 'last_name'), [$like($name)])
                ->orWhereRaw($joined('last_name', 'first_name'), [$like($name)]))))
            ->orWhere('office_code', 'ilike', $term));
    }

    /** @return array<string, mixed>|null the deepest place picked in the filters */
    private function pickedPlace(Request $request): ?array
    {
        $picked = collect(self::PLACE_FILTERS)->mapWithKeys(fn ($key) => [$key => $request->filled($key) ? $request->integer($key) : null])->all();
        $names = Places::namer(collect([$picked]))($picked);

        return $names['commune'] ?? $names['district'] ?? $names['province'];
    }

    /**
     * Working staff (party people too) to pick from, and where each already
     * is on this list in the year. `role` is null on the Agents list.
     *
     * @param  class-string<CommuneMember|PartyAgent>  $list
     * @return Collection<int, array<string, mixed>>
     */
    private function pickableStaff(string $list, int $year): Collection
    {
        $taken = $list::query()->where('election_year', $year)->get();
        $communes = Places::namer($taken);
        $takenBy = $taken->keyBy('staff_id');

        return Staff::query()->whereIn('status', Staff::STATUSES_WORKING)->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'employee_code', 'first_name', 'last_name', 'gender', 'phone'])
            ->map(function (Staff $s) use ($takenBy, $communes) {
                $on = $takenBy->get($s->id);

                return [
                    'id' => $s->id,
                    'name' => $s->fullName(),
                    'employee_code' => $s->employee_code,
                    'gender' => $s->gender,
                    'phone' => $s->phone,
                    'taken' => $on === null ? null : [
                        'member_id' => $on->id,
                        'role' => $on instanceof CommuneMember ? $on->role : null,
                        'commune' => $communes($on)['commune'],
                    ],
                ];
            })->values();
    }

    /**
     * Both connections: the person and the list are the school's, a new login
     * (and the role it needs) is central.
     *
     * @template T
     *
     * @param  \Closure(): T  $save
     * @return T
     */
    private function saving(\Closure $save): mixed
    {
        return DB::transaction(fn () => DB::connection('tenant')->transaction($save));
    }

    /** @return array<string, string> */
    private function passwordMeta(?string $password): array
    {
        return $password === null ? [] : ['temporary_password' => $password];
    }

    /**
     * The details sent under `person`: a new person, or changes to the party
     * person already on this row. Null when none were sent.
     *
     * @return array{details: array<string, mixed>, create_login: bool}|null
     */
    private function validatedPerson(Request $request, ?Model $member): ?array
    {
        if (! $request->has('person')) {
            return null;
        }

        $staff = $member?->staff;
        if ($member !== null && ($staff === null || $staff->trashed() || $staff->position?->party_role === null || $request->integer('staff_id') !== $staff->id)) {
            // An employee's details are changed in HRM > Staff, with its permissions.
            throw ValidationException::withMessages(['person' => __('party.members.editInStaff')]);
        }

        $createLogin = $request->boolean('person.create_login') && $staff?->user_id === null;
        if ($createLogin) {
            // A login is a staff account: it takes the same permission as Add Staff.
            abort_unless((bool) $request->user()?->can('create', Staff::class), 403);
        }
        $phone = match (true) {
            $createLogin => ['required', 'string', 'max:32', UniqueAccountIdentity::phone()],
            $staff?->user_id !== null => ['required', 'string', 'max:32'],
            default => ['nullable', 'string', 'max:32'],
        };
        $data = $request->validate([
            'person' => ['array'],
            'person.first_name' => ['required', 'string', 'max:255'],
            'person.last_name' => ['required', 'string', 'max:255'],
            'person.gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'person.date_of_birth' => ['nullable', 'date', 'before:today'],
            'person.national_id' => ['nullable', 'string', 'max:50'],
            'person.phone' => $phone,
            'person.create_login' => ['sometimes', 'boolean'],
        ], attributes: ['person.first_name' => __('party.members.firstName'), 'person.last_name' => __('party.members.lastName'), 'person.phone' => __('party.phone')]);

        return [
            'details' => collect(self::PERSON_FIELDS)->mapWithKeys(fn (string $field) => [$field => $data['person'][$field] ?? null])->all(),
            'create_login' => $createLogin,
        ];
    }

    /** @return array<string, list<string>> the rules both lists share for where a person lives and their member date */
    private function livingRules(): array
    {
        // The school's today: the server's clock is hours behind it.
        $today = now(app(TenantContext::class)->get()?->timezone ?: 'Asia/Phnom_Penh')->toDateString();

        return [
            'village_id' => ['nullable', 'integer'],
            'address' => ['nullable', 'string', 'max:255'],
            'joined_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
        ];
    }

    /**
     * A picked village (in the row's commune) is also written as the address,
     * which the lists and documents show; without one the address sent is kept.
     *
     * @param  array<string, mixed>  $data  validated with livingRules()
     * @return array{village_id: int|null, address: string|null, joined_on: string|null}
     */
    private function living(array $data): array
    {
        $village = null;
        if (isset($data['village_id'])) {
            $village = Village::query()->where('commune_id', $data['commune_id'])->find($data['village_id']);
            if ($village === null) {
                throw ValidationException::withMessages(['village_id' => __('party.members.chooseVillage')]);
            }
        }

        return [
            'village_id' => $village?->id,
            'address' => $village !== null ? $village->name_km : ($data['address'] ?? null),
            'joined_on' => $data['joined_on'] ?? null,
        ];
    }

    /**
     * Where a row's person lives, for the lists and the form. An address with
     * no picked village that names one of the commune's is that village.
     *
     * @return array{village_id: int|null, address: string|null, joined_on: string|null}
     */
    private function livingOf(CommuneMember|PartyAgent $row, PlaceMatcher $places): array
    {
        return [
            'village_id' => $row->village_id ?? ($row->address === null ? null : $places->villageIn($row->commune_id, $row->address)),
            'address' => $row->address,
            'joined_on' => $row->joined_on?->toDateString(),
        ];
    }

    /**
     * Where and who a row is, checked. `staff_id` is 0 for a new person
     * (filled in once they are saved).
     *
     * @param  class-string<CommuneMember|PartyAgent>  $list
     * @param  array<string, mixed>  $data  election_year, commune_id, and staff_id unless it is a new person
     * @return array{election_year: int, province_id: int, district_id: int, commune_id: int, staff_id: int}
     */
    private function placement(string $list, array $data, ?Model $row): array
    {
        $places = Places::ancestry('commune', (int) $data['commune_id']);
        if ($places === null) {
            throw ValidationException::withMessages(['commune_id' => __('party.members.chooseCommune')]);
        }
        $other = ! isset($data['staff_id']) ? null : $list::query()->where('election_year', $data['election_year'])->where('staff_id', $data['staff_id'])
            ->when($row !== null, fn (Builder $q) => $q->whereKeyNot($row->getKey()))->first();
        if ($other !== null) {
            $commune = Places::namer(collect([$other]))($other)['commune'];
            throw ValidationException::withMessages(['staff_id' => __('party.members.alreadyOn', ['commune' => $commune['name_latin'] ?? '', 'year' => $data['election_year']])]);
        }

        return [
            'election_year' => (int) $data['election_year'],
            'province_id' => $places['province_id'],
            'district_id' => (int) $places['district_id'],
            'commune_id' => (int) $places['commune_id'],
            'staff_id' => (int) ($data['staff_id'] ?? 0),
        ];
    }

    /**
     * @param  Collection<int, covariant Model>  $rows
     * @return Collection<string, Village> the staff records' villages, by code
     */
    private function villagesOf(Collection $rows): Collection
    {
        $codes = $rows->map(fn (Model $row) => $row->staff?->village_code)->filter()->unique()->values();

        return $codes->isEmpty() ? collect() : Village::query()->whereIn('code', $codes)->get(['code', 'name_km', 'name_latin'])->keyBy('code');
    }

    /**
     * The staff details a row shows.
     *
     * @param  Collection<string, Village>  $villages  see villagesOf()
     * @return array<string, mixed>|null
     */
    private function personOf(?Staff $s, Collection $villages): ?array
    {
        if ($s === null) {
            return null;
        }
        $village = $s->village_code ? $villages->get($s->village_code) : null;

        return [
            'id' => $s->id,
            'employee_code' => $s->employee_code,
            'name' => $s->fullName(),
            'first_name' => $s->first_name,
            'last_name' => $s->last_name,
            'other_name' => $s->other_name,
            'gender' => $s->gender,
            'date_of_birth' => $s->date_of_birth?->toDateString(),
            'national_id' => $s->national_id,
            'phone' => $s->phone,
            'position' => $s->position?->name,
            // A party person (not an employee): their details can be changed here.
            'party_role' => $s->position?->party_role,
            'has_login' => $s->user_id !== null,
            'village' => $village === null ? null : ['name_km' => $village->name_km, 'name_latin' => $village->name_latin],
            'photo_url' => $s->photoUrl(),
            // No longer working (left, suspended or deleted): the list still shows them, marked.
            'left' => $s->trashed() || ! in_array($s->status, Staff::STATUSES_WORKING, true),
        ];
    }
}
