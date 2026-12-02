<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PartyUnit;
use App\Models\User;
use App\Support\Authorization\Permissions;

/** Political Party > Party Structure: party-structure.view / create / update / delete. */
class PartyUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::PARTY_STRUCTURE_VIEW);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::PARTY_STRUCTURE_CREATE);
    }

    public function update(User $user, PartyUnit $unit): bool
    {
        return $user->hasPermission(Permissions::PARTY_STRUCTURE_UPDATE);
    }

    public function delete(User $user, PartyUnit $unit): bool
    {
        return $user->hasPermission(Permissions::PARTY_STRUCTURE_DELETE);
    }
}
