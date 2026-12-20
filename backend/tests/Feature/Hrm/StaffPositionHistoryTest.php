<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

use App\Models\Position;
use App\Models\Role;
use App\Models\Staff;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

class StaffPositionHistoryTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private Role $teacherRole;

    private Role $headRole;

    private Position $teacher;

    private Position $head;

    private function staff(array $extra = []): Staff
    {
        $this->teacherRole = Role::factory()->forTenant($this->tenant)->create(['name' => 'Teacher']);
        $this->headRole = Role::factory()->forTenant($this->tenant)->create(['name' => 'Head']);
        $this->teacher = Position::factory()->create(['name' => 'Teacher', 'role_id' => $this->teacherRole->id]);
        $this->head = Position::factory()->create(['name' => 'Head of department', 'role_id' => $this->headRole->id]);

        $id = $this->postJson('/api/v1/staff', [
            'first_name' => 'Sok', 'last_name' => 'Dara', 'phone' => '012000111',
            'position_id' => $this->teacher->id, 'hire_date' => '2024-01-15', ...$extra,
        ])->assertCreated()->json('data.id');

        return Staff::query()->findOrFail($id);
    }

    /** @return list<array{string, string, ?string}> position, start, end — newest first */
    private function history(Staff $staff): array
    {
        return array_map(
            fn (array $r) => [$r['position']['name'], $r['start_date'], $r['end_date']],
            $this->getJson("/api/v1/staff/{$staff->id}/positions")->assertOk()->json('data'),
        );
    }

    public function test_a_new_staff_member_starts_with_their_position_from_the_hire_date(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STAFF_CREATE, Permissions::STAFF_VIEW]);
        $staff = $this->staff();

        $this->assertSame([['Teacher', '2024-01-15', null]], $this->history($staff));
    }

    public function test_a_new_position_ends_the_current_one_the_day_before_and_changes_the_role(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STAFF_CREATE, Permissions::STAFF_VIEW, Permissions::STAFF_UPDATE]);
        $staff = $this->staff();

        $this->postJson("/api/v1/staff/{$staff->id}/positions", [
            'position_id' => $this->head->id, 'start_date' => '2026-03-01', 'note' => 'Promoted',
        ])->assertCreated()->assertJsonPath('data.0.note', 'Promoted');

        $this->assertSame([
            ['Head of department', '2026-03-01', null],
            ['Teacher', '2024-01-15', '2026-02-28'],
        ], $this->history($staff));

        $staff->refresh();
        $this->assertSame($this->head->id, $staff->position_id);
        $staff->user->forgetPermissionCache();
        $this->assertTrue($staff->user->hasRole($this->headRole->slug));
        $this->assertFalse($staff->user->hasRole($this->teacherRole->slug));

        // And back again later: the head position ends the day before.
        $this->postJson("/api/v1/staff/{$staff->id}/positions", ['position_id' => $this->teacher->id, 'start_date' => '2026-09-10'])->assertCreated();
        $this->assertSame([
            ['Teacher', '2026-09-10', null],
            ['Head of department', '2026-03-01', '2026-09-09'],
            ['Teacher', '2024-01-15', '2026-02-28'],
        ], $this->history($staff));
    }

    public function test_the_new_start_date_must_be_after_the_current_positions_start_and_a_different_position(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STAFF_CREATE, Permissions::STAFF_VIEW, Permissions::STAFF_UPDATE]);
        $staff = $this->staff();

        $this->postJson("/api/v1/staff/{$staff->id}/positions", ['position_id' => $this->head->id, 'start_date' => '2024-01-15'])
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->postJson("/api/v1/staff/{$staff->id}/positions", ['position_id' => $this->teacher->id, 'start_date' => '2026-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('position_id');

        $this->assertSame([['Teacher', '2024-01-15', null]], $this->history($staff));
    }

    public function test_changing_the_position_field_on_the_form_is_recorded_from_today(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STAFF_CREATE, Permissions::STAFF_VIEW, Permissions::STAFF_UPDATE]);
        $staff = $this->staff();
        $today = now('Asia/Phnom_Penh')->toDateString();

        $this->putJson("/api/v1/staff/{$staff->id}", ['position_id' => $this->head->id])->assertOk();
        // A second change the same day corrects today's row rather than adding one.
        $this->putJson("/api/v1/staff/{$staff->id}", ['position_id' => $this->teacher->id])->assertOk();
        $this->putJson("/api/v1/staff/{$staff->id}", ['position_id' => $this->head->id])->assertOk();

        $this->assertSame([
            ['Head of department', $today, null],
            ['Teacher', '2024-01-15', now('Asia/Phnom_Penh')->subDay()->toDateString()],
        ], $this->history($staff));
    }

    public function test_changing_the_position_needs_staff_update(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::STAFF_CREATE, Permissions::STAFF_VIEW]);
        $staff = $this->staff();

        $this->postJson("/api/v1/staff/{$staff->id}/positions", ['position_id' => $this->head->id, 'start_date' => '2026-03-01'])->assertForbidden();
    }
}
