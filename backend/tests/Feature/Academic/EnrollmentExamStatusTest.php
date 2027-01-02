<?php

declare(strict_types=1);

namespace Tests\Feature\Academic;

use App\Models\Enrollment;
use App\Models\ExamApplication;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Class > Students > Exam status: is this student in the exam list? */
class EnrollmentExamStatusTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    public function test_the_roster_shows_the_newest_exam_application_that_is_not_deleted(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_VIEW]);
        $class = SchoolClass::factory()->create();
        $make = function () use ($class): Enrollment {
            return Enrollment::factory()->forClass($class)->forStudent(Student::factory()->create())->create();
        };
        $exam = fn (Enrollment $e, string $status) => ExamApplication::factory()
            ->forStudent($e->student)->forEnrollment($e)->create(['status' => $status, 'exam_date' => '2027-02-01']);

        $sent = $make();
        $exam($sent, ExamApplication::STATUS_REJECTED);
        $exam($sent, ExamApplication::STATUS_DRAFT);
        $exam($sent, ExamApplication::STATUS_APPROVED)->delete();
        $notSent = $make();
        $removed = $make();
        $exam($removed, ExamApplication::STATUS_DRAFT)->delete();

        $rows = collect($this->getJson('/api/v1/enrollments?filter[class_id]='.$class->id)->assertOk()->json('data'))->keyBy('id');

        $this->assertSame('draft', $rows[$sent->id]['exam']['status']);
        $this->assertSame('2027-02-01', $rows[$sent->id]['exam']['exam_date']);
        $this->assertArrayHasKey('exam', $rows[$notSent->id]);
        $this->assertNull($rows[$notSent->id]['exam']);
        $this->assertNull($rows[$removed->id]['exam']);
    }
}
