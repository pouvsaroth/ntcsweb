<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Http\Resources\EnrollmentResource;
use App\Models\CoursePackage;
use App\Models\Enrollment;
use App\Models\ExamApplication;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasAcademicCatalog;
use Tests\TestCase;

/**
 * A student who pays by month finishes one course (scored or Not Exam) and
 * goes on to a new one in the same class: a new enrollment with its own
 * Enrollment Code, the monthly billing carrying on with it.
 */
class MonthlyContinueTest extends TestCase
{
    use HasAcademicAdmin, HasAcademicCatalog, RefreshDatabase;

    private CoursePackage $excelPackage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdminWithPermissions([
            Permissions::ENROLLMENTS_CREATE, Permissions::ENROLLMENTS_UPDATE, Permissions::INVOICES_VIEW, Permissions::INVOICES_CREATE,
        ]);
        $this->setUpAcademicCatalog();
        $this->excelPackage = CoursePackage::factory()->forProgram($this->computerProgram)->create([
            'code' => 'EXCEL2024', 'name' => 'MS Excel 2024', 'product_id' => $this->msWordPackage->product_id,
        ]);
    }

    private function monthlyWord(string $start = '2026-10-26'): Enrollment
    {
        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => Student::factory()->create()->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'enrolled_at' => $start,
            'fee_type' => 'monthly',
        ])->assertCreated();
        $enrollment = Enrollment::query()->latest('id')->firstOrFail();
        $enrollment->update(['status' => Enrollment::STATUS_ACTIVE]);

        return $enrollment;
    }

    public function test_a_finished_monthly_student_goes_on_to_a_new_course_with_a_new_code_and_the_billing_carries_on(): void
    {
        $word = $this->monthlyWord();
        $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$word->id]])->assertCreated(); // month 2
        $word->update(['status' => Enrollment::STATUS_COMPLETED]); // scored

        $offer = $this->getJson('/api/v1/monthly-students/continuable?'.http_build_query(['enrollment_ids' => [$word->id]]))->assertOk()->json('data');
        $this->assertCount(1, $offer);
        $this->assertContains('MS Excel 2024', array_column($offer[0]['courses'], 'name'));

        $made = $this->postJson('/api/v1/monthly-students/continue', ['items' => [
            ['enrollment_id' => $word->id, 'course_package_id' => $this->excelPackage->id, 'start_on' => '2026-12-21'],
        ]])->assertCreated()->json('data.0');

        $excel = Enrollment::query()->findOrFail($made['enrollment_id']);
        $this->assertSame($word->class_id, $excel->class_id);
        $this->assertSame($word->id, $excel->continues_enrollment_id);
        $this->assertNotSame($word->enrollments_code, $excel->enrollments_code);
        $this->assertStringEndsWith('-02', $excel->enrollments_code);
        $this->assertSame(Enrollment::STATUS_ACTIVE, $excel->status);

        // Monthly Invoice now lists the new course, same cycle: 2 months billed, next on 26-12.
        $this->getJson('/api/v1/monthly-invoices')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $excel->id)
            ->assertJsonPath('data.0.monthly_invoices_count', 2)
            ->assertJsonPath('data.0.next_payment_date', '2026-12-26');

        // Next invoice bills month 3 on the new course; Details shows all three.
        $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$excel->id]])->assertCreated()->assertJsonPath('data.created.0.due_date', '2026-12-26');
        $months = array_column($this->getJson("/api/v1/monthly-invoices/{$excel->id}/payments")->json('data.invoices'), 'month');
        $this->assertSame([1, 2, 3], $months);
        $this->getJson('/api/v1/monthly-invoices')->assertJsonPath('data.0.next_payment_date', '2027-01-26');

        // Studying again: on Monthly Invoice as the new course, and not offered to go on twice.
        $this->assertContains($excel->id, array_column($this->getJson('/api/v1/monthly-invoices')->json('data'), 'id'));
        $this->assertCount(0, $this->getJson('/api/v1/monthly-students/continuable?'.http_build_query(['enrollment_ids' => [$word->id]]))->json('data'));
        $this->postJson('/api/v1/monthly-students/continue', ['items' => [
            ['enrollment_id' => $word->id, 'course_package_id' => $this->excelPackage->id, 'start_on' => '2026-12-21'],
        ]])->assertUnprocessable();
    }

    public function test_grades_can_ask_by_exam_application(): void
    {
        $word = $this->monthlyWord();
        $application = ExamApplication::factory()->forStudent($word->student)->forEnrollment($word)->create();
        $word->update(['status' => Enrollment::STATUS_COMPLETED]);

        $this->getJson('/api/v1/monthly-students/continuable?'.http_build_query(['exam_application_ids' => [$application->id]]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.enrollment_id', $word->id);
    }

    public function test_a_student_who_does_not_pay_by_month_is_not_offered_and_cannot_go_on(): void
    {
        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => Student::factory()->create()->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'enrolled_at' => '2026-10-26',
            'fee_type' => 'term',
        ])->assertCreated();
        $term = Enrollment::query()->latest('id')->firstOrFail();
        $term->update(['status' => Enrollment::STATUS_COMPLETED]);

        $this->assertCount(0, $this->getJson('/api/v1/monthly-students/continuable?'.http_build_query(['enrollment_ids' => [$term->id]]))->json('data'));
        $this->postJson('/api/v1/monthly-students/continue', ['items' => [
            ['enrollment_id' => $term->id, 'course_package_id' => $this->excelPackage->id, 'start_on' => '2026-12-21'],
        ]])->assertUnprocessable();
        $this->assertSame(1, Enrollment::query()->count());
    }

    public function test_the_new_course_shows_monthly_before_its_first_invoice(): void
    {
        $word = $this->monthlyWord();
        $id = $this->postJson('/api/v1/monthly-students/continue', ['items' => [
            ['enrollment_id' => $word->id, 'course_package_id' => $this->excelPackage->id, 'start_on' => now()->toDateString()],
        ]])->assertCreated()->json('data.0.enrollment_id');

        $excel = Enrollment::query()->with('invoiceItems.invoice')->findOrFail($id);
        $this->assertCount(0, $excel->invoiceItems);
        $this->assertSame('monthly', (new EnrollmentResource($excel))->resolve()['payment_type']);
        // Its videos stay locked, like any course paid by month.
        $this->assertSame(['watch' => [], 'monthly' => [$this->excelPackage->id]], $excel->student->videoCourseIds());
    }

    public function test_going_on_while_still_studying_completes_the_old_course(): void
    {
        $word = $this->monthlyWord();

        $this->postJson('/api/v1/monthly-students/continue', ['items' => [
            ['enrollment_id' => $word->id, 'course_package_id' => $this->excelPackage->id, 'start_on' => now()->toDateString()],
        ]])->assertCreated();

        $this->assertSame(Enrollment::STATUS_COMPLETED, $word->fresh()->status);
    }
}
