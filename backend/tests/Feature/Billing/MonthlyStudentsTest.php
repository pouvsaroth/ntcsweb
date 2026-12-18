<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\CoursePackage;
use App\Models\Enrollment;
use App\Models\EnrollmentCourseAssignment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use App\Support\Billing\InvoiceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasAcademicCatalog;
use Tests\TestCase;

/**
 * Invoices > Monthly students: students who pay by month and the courses
 * they study on that payment, with dates — and one exam per course's book.
 */
class MonthlyStudentsTest extends TestCase
{
    use HasAcademicAdmin, HasAcademicCatalog, RefreshDatabase;

    private CoursePackage $excelPackage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inSchool();
        $this->setUpAcademicCatalog();
        $this->excelPackage = CoursePackage::factory()->forProgram($this->computerProgram)->create(['code' => 'EXCEL2024', 'name' => 'MS Excel 2024']);
        $this->excelPackage->books()->sync([$this->excelBook->getKey()]);
        // The Word course teaches only Word here, so its exam is Word's.
        $this->msWordPackage->books()->sync([$this->msWordBook->getKey()]);
    }

    private function enrollment(string $paymentType = 'monthly', string $invoiceStatus = InvoiceStatus::ISSUED, array $attributes = []): Enrollment
    {
        $enrollment = Enrollment::factory()->create([
            'student_id' => Student::factory()->create()->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            ...$attributes,
        ]);
        InvoiceItem::factory()->create([
            'invoice_id' => Invoice::factory()->create(['student_id' => $enrollment->student_id, 'payment_type' => $paymentType, 'status' => $invoiceStatus])->id,
            'reference_type' => $enrollment->getMorphClass(),
            'reference_id' => $enrollment->id,
        ]);

        return $enrollment;
    }

    public function test_only_studying_students_who_pay_by_month_are_listed(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::INVOICES_VIEW]);
        $monthly = $this->enrollment();
        $online = $this->enrollment('monthly_online');
        $this->enrollment('term');
        $this->enrollment('monthly', InvoiceStatus::CANCELLED);
        $this->enrollment('monthly', InvoiceStatus::ISSUED, ['status' => Enrollment::STATUS_COMPLETED]);

        $response = $this->getJson('/api/v1/monthly-students')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.without_course', 2);

        $this->assertEqualsCanonicalizing([$monthly->id, $online->id], array_column($response->json('data'), 'enrollment_id'));
        $this->assertContains(['id' => $this->excelPackage->id, 'name' => 'MS Excel 2024'], $response->json('meta.courses'));
    }

    public function test_courses_are_given_with_dates_and_today_s_one_is_current(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::INVOICES_VIEW, Permissions::ENROLLMENTS_UPDATE]);
        $enrollment = $this->enrollment();
        $today = now();

        $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->msWordPackage->id,
            'start_date' => $today->copy()->subDays(14)->toDateString(),
            'end_date' => $today->copy()->subDay()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.course_package.name', 'MS Word 2024');

        $excel = $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->excelPackage->id,
            'start_date' => $today->toDateString(),
            'note' => ' Finished Word ',
        ])->assertCreated()->assertJsonPath('data.end_date', null)->assertJsonPath('data.note', 'Finished Word');

        $this->getJson('/api/v1/monthly-students')
            ->assertOk()
            ->assertJsonPath('meta.without_course', 0)
            ->assertJsonPath('data.0.current_assignment_id', $excel->json('data.id'))
            ->assertJsonCount(2, 'data.0.assignments')
            ->assertJsonPath('data.0.assignments.0.course_package.name', 'MS Word 2024');
    }

    public function test_periods_may_not_overlap_and_must_end_after_they_start(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_UPDATE]);
        $enrollment = $this->enrollment();
        EnrollmentCourseAssignment::query()->create(['enrollment_id' => $enrollment->id, 'course_package_id' => $this->msWordPackage->id, 'start_date' => '2026-12-01']);

        // The Word course has no end date, so anything after it overlaps.
        $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->excelPackage->id, 'start_date' => '2026-12-15',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_date');

        $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->excelPackage->id, 'start_date' => '2026-11-20', 'end_date' => '2026-11-10',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_date');

        // Before it is fine.
        $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->excelPackage->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-30',
        ])->assertCreated();
    }

    public function test_a_course_can_be_ended_changed_and_removed(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_UPDATE]);
        $enrollment = $this->enrollment();
        $word = EnrollmentCourseAssignment::query()->create(['enrollment_id' => $enrollment->id, 'course_package_id' => $this->msWordPackage->id, 'start_date' => '2026-12-01']);

        $this->putJson("/api/v1/monthly-student-courses/{$word->id}", [
            'course_package_id' => $this->msWordPackage->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-14',
        ])->assertOk()->assertJsonPath('data.end_date', '2026-12-14');

        // Ended, so Excel can follow; its own row doesn't count as an overlap when edited.
        $excel = $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->excelPackage->id, 'start_date' => '2026-12-15',
        ])->assertCreated();
        $this->putJson("/api/v1/monthly-student-courses/{$excel->json('data.id')}", [
            'course_package_id' => $this->excelPackage->id, 'start_date' => '2026-12-16',
        ])->assertOk();

        $this->deleteJson("/api/v1/monthly-student-courses/{$word->id}")->assertOk();
        $this->assertDatabaseMissing('enrollment_course_assignments', ['id' => $word->id], 'tenant');
    }

    public function test_only_a_studying_monthly_enrollment_can_be_given_courses(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_UPDATE]);
        $body = ['course_package_id' => $this->excelPackage->id, 'start_date' => '2026-12-01'];

        $this->postJson("/api/v1/monthly-students/{$this->enrollment('term')->id}/courses", $body)->assertUnprocessable();
        $completed = $this->enrollment('monthly', InvoiceStatus::ISSUED, ['status' => Enrollment::STATUS_COMPLETED]);
        $this->postJson("/api/v1/monthly-students/{$completed->id}/courses", $body)->assertUnprocessable();
    }

    public function test_permissions(): void
    {
        $enrollment = $this->enrollment();
        $this->actingAsAdminWithPermissions([Permissions::INVOICES_VIEW]);

        $this->getJson('/api/v1/monthly-students')->assertOk();
        $this->postJson("/api/v1/monthly-students/{$enrollment->id}/courses", [
            'course_package_id' => $this->excelPackage->id, 'start_date' => '2026-12-01',
        ])->assertForbidden();

        $this->actingAsAdminWithPermissions([]);
        $this->getJson('/api/v1/monthly-students')->assertForbidden();
    }

    public function test_send_to_exam_takes_the_book_of_today_s_course_once_per_book(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::EXAM_APPLICATIONS_CREATE]);
        $enrollment = $this->enrollment();
        $word = EnrollmentCourseAssignment::query()->create(['enrollment_id' => $enrollment->id, 'course_package_id' => $this->msWordPackage->id, 'start_date' => now()->subDays(14)->toDateString()]);

        $this->postJson('/api/v1/exam-applications', ['enrollment_id' => $enrollment->id, 'status' => 'draft'])
            ->assertCreated()->assertJsonPath('data.book.id', $this->msWordBook->id);

        // Finished Word, now on Excel: a second exam, for Excel.
        $word->update(['end_date' => now()->subDay()->toDateString()]);
        EnrollmentCourseAssignment::query()->create(['enrollment_id' => $enrollment->id, 'course_package_id' => $this->excelPackage->id, 'start_date' => now()->toDateString()]);

        $this->postJson('/api/v1/exam-applications', ['enrollment_id' => $enrollment->id, 'status' => 'draft'])
            ->assertCreated()->assertJsonPath('data.book.id', $this->excelBook->id);

        // The same book twice is still refused.
        $this->postJson('/api/v1/exam-applications', ['enrollment_id' => $enrollment->id, 'status' => 'draft'])
            ->assertUnprocessable()->assertJsonValidationErrors('enrollment_id');
        $this->postJson('/api/v1/exam-applications', ['enrollment_id' => $enrollment->id, 'book_id' => $this->msWordBook->id])
            ->assertUnprocessable()->assertJsonValidationErrors('enrollment_id');
    }
}
