<?php

declare(strict_types=1);

namespace Tests\Feature\Academic;

use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Support\Academic\AttendanceStatus;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Class > Students > Total absent: absent + late + permission, and the days behind it. */
class EnrollmentAbsentCountTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    public function test_total_absent_counts_absent_late_and_permission_and_matches_the_detail(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_VIEW, Permissions::ATTENDANCE_VIEW]);
        $class = SchoolClass::factory()->create();
        $make = fn (): Enrollment => Enrollment::factory()->forClass($class)->forStudent(Student::factory()->create())->create();
        [$missed, $never] = [$make(), $make()];

        foreach ([AttendanceStatus::ABSENT, AttendanceStatus::LATE, AttendanceStatus::EXCUSED, AttendanceStatus::PRESENT] as $i => $status) {
            AttendanceRecord::factory()->forEnrollment($missed)->onDate('2026-12-0'.($i + 1))->status($status)->create();
        }
        AttendanceRecord::factory()->forEnrollment($never)->onDate('2026-12-01')->status(AttendanceStatus::PRESENT)->create();

        $rows = collect($this->getJson('/api/v1/enrollments?filter[class_id]='.$class->id)->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(3, $rows[$missed->id]['absent_count']);
        $this->assertSame(0, $rows[$never->id]['absent_count']);

        $this->getJson("/api/v1/attendance?filter[enrollment_id]={$missed->id}&filter[status]=ABSENT,EXCUSED,LATE")
            ->assertOk()->assertJsonCount(3, 'data');
    }
}
