<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PartyAgent;
use App\Models\User;
use App\Support\Authorization\Permissions;

/** Political Party > Candidates & Agents, Agents: the same commune-members.view / create / update / delete. */
class PartyAgentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::COMMUNE_MEMBERS_VIEW);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::COMMUNE_MEMBERS_CREATE);
    }

    public function update(User $user, PartyAgent $agent): bool
    {
        return $user->hasPermission(Permissions::COMMUNE_MEMBERS_UPDATE);
    }

    public function delete(User $user, PartyAgent $agent): bool
    {
        return $user->hasPermission(Permissions::COMMUNE_MEMBERS_DELETE);
    }
}
