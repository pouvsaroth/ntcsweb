<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Staff;

/**
 * Gives a staff member without one a login: their phone number is both the
 * sign-in and the first password, and their position's role decides what it
 * opens. Callers check the phone (present, not used by another account) and
 * run inside a transaction on both the central and the school connection.
 */
final class StaffLoginCreator
{
    public function __construct(private readonly UserProvisioningService $provisioning) {}

    /** @return string the first password (shown once) */
    public function create(Staff $staff): string
    {
        $staff->loadMissing('position.role');
        $provisioned = $this->provisioning->provision([
            'name' => $staff->fullName(),
            'email' => $staff->email,
            'phone' => (string) $staff->phone,
        ], $staff->position->role);
        $staff->forceFill(['user_id' => $provisioned['user']->id])->save();

        return $provisioned['temporary_password'];
    }
}
