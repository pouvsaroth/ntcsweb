<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\Position;
use App\Models\Staff;
use App\Models\StaffPositionHistory;
use App\Support\Audit\AuditAction;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HRM > Staff > Position history. A staff member holds one position at a
 * time; giving them a new one ends the open history row the day before the
 * new one starts, then opens a row for the new one. The staff record's
 * `position_id` is always the open row's, and the linked login's role
 * follows it (syncRole()).
 */
final class StaffPositionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The tracked change: a new position from `$startDate` (Y-m-d), with a note. */
    public function change(Staff $staff, int $positionId, string $startDate, ?string $note, ?int $by): Staff
    {
        return DB::connection('tenant')->transaction(function () use ($staff, $positionId, $startDate, $note, $by) {
            /** @var Staff $staff */
            $staff = Staff::query()->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();
            if ($staff->position_id === $positionId) {
                throw ValidationException::withMessages(['position_id' => __('This is already their position.')]);
            }

            $this->record($staff, $positionId, $startDate, $note, $by, correctSameDay: false);

            $previous = $staff->position_id;
            $staff->update(['position_id' => $positionId]);
            $this->syncRole($staff, $previous);

            return $staff;
        });
    }

    /**
     * Adds the history row for a position the staff member now holds, ending
     * the open one the day before. The open row must start before
     * `$startDate`; with `$correctSameDay` (a quick edit of the Position field,
     * or a new staff member) an open row from that same day or later is
     * corrected to the new position instead.
     */
    public function record(Staff $staff, int $positionId, string $startDate, ?string $note, ?int $by, bool $correctSameDay = true): void
    {
        $start = Carbon::parse($startDate)->startOfDay();
        /** @var StaffPositionHistory|null $open */
        $open = StaffPositionHistory::query()
            ->where('staff_id', $staff->getKey())
            ->whereNull('end_date')
            ->latest('start_date')->latest('id')
            ->first();

        if ($open !== null && $open->start_date->gte($start)) {
            if (! $correctSameDay) {
                throw ValidationException::withMessages(['start_date' => __('The start date must be after :date, when the current position started.', ['date' => $open->start_date->format('d-m-Y')])]);
            }
            $open->update(['position_id' => $positionId, 'note' => $note ?? $open->note, 'changed_by' => $by]);

            return;
        }

        $open?->update(['end_date' => $start->copy()->subDay()->toDateString()]);
        StaffPositionHistory::query()->create([
            'staff_id' => $staff->getKey(),
            'position_id' => $positionId,
            'start_date' => $start->toDateString(),
            'note' => $note,
            'changed_by' => $by,
        ]);
    }

    /**
     * A Position change re-syncs the linked user's role: the old position's
     * role is detached and the new one attached — never a blanket `sync()`,
     * so any other role the user separately holds is left alone.
     */
    public function syncRole(Staff $staff, ?int $previousPositionId): void
    {
        if ($staff->user_id === null || $previousPositionId === $staff->position_id) {
            return;
        }
        $oldRole = Position::query()->with('role')->find($previousPositionId)?->role;
        $newRole = Position::query()->with('role')->find($staff->position_id)?->role;

        if ($oldRole !== null && $newRole !== null && $oldRole->isNot($newRole)) {
            $staff->user->detachRoles($oldRole);
            $staff->user->attachRoles($newRole);

            // A relationship change, invisible to Auditable's column
            // diffing — the one place this needs an explicit call.
            $this->audit->log(
                AuditAction::ROLE_CHANGE,
                'Users',
                $staff->user,
                old: ['role' => $oldRole->name],
                new: ['role' => $newRole->name],
                description: "Changed user role from {$oldRole->name} to {$newRole->name}",
            );
        }
    }
}
