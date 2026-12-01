<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\Position;
use App\Models\Role;
use App\Models\Staff;
use App\Services\Academic\StaffIdGenerator;
use App\Services\Auth\StaffLoginCreator;
use App\Support\Tenancy\TenantContext;

/**
 * Political Party people who are not employees: kept in HRM > Staff under a
 * party position (Candidate / Agent), with a login only when asked for.
 * Callers run inside a transaction on both the central and the school
 * connection.
 */
final class PartyPeople
{
    /** The role of the positions made here; opens nothing until the school gives it permissions. */
    public const ROLE_SLUG = 'party-member';

    private const POSITION_NAMES = [
        Position::PARTY_CANDIDATE => 'Candidate',
        Position::PARTY_AGENT => 'Agent',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly StaffIdGenerator $codes,
        private readonly StaffLoginCreator $logins,
    ) {}

    /**
     * A new person in the school's position for `$partyRole`.
     *
     * @param  array<string, mixed>  $details  staff fields
     * @return array{0: Staff, 1: string|null} the person, and their first password when a login was made
     */
    public function create(string $partyRole, array $details, bool $createLogin): array
    {
        $staff = Staff::query()->create([
            ...$details,
            'position_id' => $this->position($partyRole)->id,
            'employee_code' => $this->codes->next($this->context->getOrFail()),
        ]);

        return [$staff, $createLogin ? $this->logins->create($staff) : null];
    }

    /**
     * Change a party person's details (employees are changed in HRM > Staff only).
     *
     * @param  array<string, mixed>  $details  staff fields
     * @return string|null their first password when a login was made
     */
    public function update(Staff $staff, array $details, bool $createLogin): ?string
    {
        $staff->update($details);

        return $createLogin && $staff->user_id === null ? $this->logins->create($staff) : null;
    }

    /** The school's first active position of this kind, made the first time it is needed. */
    private function position(string $partyRole): Position
    {
        $position = Position::query()->active()->where('party_role', $partyRole)->orderBy('id')->first();
        if ($position !== null) {
            return $position;
        }

        // A position name is used once (deleted ones too); an employee position
        // that already has this name is never turned into a party one.
        $name = self::POSITION_NAMES[$partyRole];
        for ($n = 1; Position::query()->withTrashed()->where('name', $name)->exists(); $n++) {
            $name = self::POSITION_NAMES[$partyRole].' (Party'.($n > 1 ? " {$n}" : '').')';
        }

        return Position::query()->create([
            'name' => $name,
            'role_id' => $this->role()->id,
            'party_role' => $partyRole,
            'status' => Position::STATUS_ACTIVE,
        ]);
    }

    private function role(): Role
    {
        $tenantId = $this->context->idOrFail();
        $role = Role::query()->where('tenant_id', $tenantId)->where('slug', self::ROLE_SLUG)->first();
        if ($role === null) {
            $role = new Role(['name' => 'Party member', 'level' => 10, 'description' => 'Political Party candidates and agents with a login.']);
            $role->forceFill(['tenant_id' => $tenantId, 'slug' => self::ROLE_SLUG, 'is_system' => false])->save();
        }

        return $role;
    }
}
