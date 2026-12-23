<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\Authorization\Permissions;

/** Political Party > Gift stock: party-stock.view / receive / issue / manage. */
class PartyStockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::PARTY_STOCK_VIEW);
    }

    public function receive(User $user): bool
    {
        return $user->hasPermission(Permissions::PARTY_STOCK_RECEIVE);
    }

    public function issue(User $user): bool
    {
        return $user->hasPermission(Permissions::PARTY_STOCK_ISSUE);
    }

    /** Add and change items, and delete movements. */
    public function manage(User $user): bool
    {
        return $user->hasPermission(Permissions::PARTY_STOCK_MANAGE);
    }
}
