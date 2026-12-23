<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\Authorization\Permissions;

/**
 * Examination > Pre Certificate uses the exam applications' permissions,
 * like the Certificate tab next to it: view to see, create to add,
 * update to edit and mark Issued, delete to remove.
 */
final class PreCertificatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::EXAM_APPLICATIONS_VIEW);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::EXAM_APPLICATIONS_CREATE);
    }

    public function update(User $user): bool
    {
        return $user->hasPermission(Permissions::EXAM_APPLICATIONS_UPDATE);
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission(Permissions::EXAM_APPLICATIONS_DELETE);
    }
}
