<?php

declare(strict_types=1);

namespace Tests\Feature\Academic;

use App\Models\Enrollment;
use App\Models\EnrollmentStatusHistory;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasAcademicCatalog;
use Tests\TestCase;

/** Class > Students > Change status: one status for many checked students (POST /enrollment-status). */
class EnrollmentBulkStatusTest extends TestCase
{
    use HasAcademicAdmin, HasAcademicCatalog, RefreshDatabase;

    private function enroll(Student $student): int
    {
        return $this->postJson('/api/v1/enrollments/package', [
            'student_id' => $student->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'fee_type' => 'term',
        ])->assertCreated()->json('data.id');
    }

    private function setUpAdmin(array $extra = [Permissions::ENROLLMENTS_CHANGE_STATUS]): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, ...$extra]);
        $this->setUpAcademicCatalog();
    }

    public function test_every_checked_student_gets_the_status_and_a_history_entry(): void
    {
        $this->setUpAdmin();
        $ids = [$this->enroll(Student::factory()->create()), $this->enroll(Student::factory()->create())];

        $this->postJson('/api/v1/enrollment-status', ['enrollment_ids' => $ids, 'status' => Enrollment::STATUS_COMPLETED])
            ->assertOk()
            ->assertJsonPath('data.saved', 2)
            ->assertJsonPath('data.skipped', 0);

        foreach ($ids as $id) {
            $this->assertSame(Enrollment::STATUS_COMPLETED, Enrollment::findOrFail($id)->status);
            $this->assertSame(Enrollment::STATUS_COMPLETED, EnrollmentStatusHistory::where('enrollment_id', $id)->firstOrFail()->to_status);
        }
    }

    public function test_rows_already_in_that_status_or_dropped_are_skipped(): void
    {
        $this->setUpAdmin([Permissions::ENROLLMENTS_CHANGE_STATUS, Permissions::ENROLLMENTS_CANCEL]);
        $active = $this->enroll(Student::factory()->create());
        $completed = $this->enroll(Student::factory()->create());
        $dropped = $this->enroll(Student::factory()->create());
        $this->postJson("/api/v1/enrollments/{$completed}/status", ['status' => Enrollment::STATUS_COMPLETED])->assertOk();
        $this->postJson("/api/v1/enrollments/{$dropped}/cancel", ['reason' => 'x'])->assertOk();

        $this->postJson('/api/v1/enrollment-status', ['enrollment_ids' => [$active, $completed, $dropped], 'status' => Enrollment::STATUS_COMPLETED])
            ->assertOk()
            ->assertJsonPath('data.saved', 1)
            ->assertJsonPath('data.skipped', 2);

        $this->assertSame(Enrollment::STATUS_COMPLETED, Enrollment::findOrFail($active)->status);
        $this->assertSame(Enrollment::STATUS_DROPPED, Enrollment::findOrFail($dropped)->status);
        $this->assertSame(1, EnrollmentStatusHistory::where('enrollment_id', $completed)->count());
    }

    public function test_a_status_needing_a_reason_requires_one(): void
    {
        $this->setUpAdmin();
        $id = $this->enroll(Student::factory()->create());

        $this->postJson('/api/v1/enrollment-status', ['enrollment_ids' => [$id], 'status' => Enrollment::STATUS_SUSPENDED])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason', 'effective_date']);

        $this->postJson('/api/v1/enrollment-status', [
            'enrollment_ids' => [$id], 'status' => Enrollment::STATUS_SUSPENDED,
            'reason' => 'Holiday', 'effective_date' => '2026-03-01',
        ])->assertOk();

        $this->assertSame('Holiday', EnrollmentStatusHistory::where('enrollment_id', $id)->firstOrFail()->reason);
    }

    public function test_an_unknown_enrollment_saves_nothing(): void
    {
        $this->setUpAdmin();
        $id = $this->enroll(Student::factory()->create());

        $this->postJson('/api/v1/enrollment-status', ['enrollment_ids' => [$id, 999999], 'status' => Enrollment::STATUS_COMPLETED])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['enrollment_ids']);

        $this->assertSame(Enrollment::STATUS_ACTIVE, Enrollment::findOrFail($id)->status);
    }

    public function test_it_requires_the_change_status_permission(): void
    {
        $this->setUpAdmin([]);
        $id = $this->enroll(Student::factory()->create());

        $this->postJson('/api/v1/enrollment-status', ['enrollment_ids' => [$id], 'status' => Enrollment::STATUS_COMPLETED])
            ->assertForbidden();
    }
}
