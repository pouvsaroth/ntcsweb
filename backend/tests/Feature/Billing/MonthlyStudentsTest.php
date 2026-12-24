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
 * Courses dated on a monthly enrollment (kept from the old Monthly students
 * tab): Send to Exam takes the book of today's course, once per book.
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
