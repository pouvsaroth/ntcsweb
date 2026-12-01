<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Student;
use App\Support\Audit\AuditAction;
use App\Support\Authorization\Permissions;
use App\Support\Billing\InvoiceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasAcademicCatalog;
use Tests\TestCase;

/** Unpaid invoices of students who leave: chosen with the status change, and the list of who still owes. */
class LeavingDebtsTest extends TestCase
{
    use HasAcademicAdmin, HasAcademicCatalog, RefreshDatabase;

    private const STAFF = [
        Permissions::ENROLLMENTS_CREATE, Permissions::ENROLLMENTS_CHANGE_STATUS, Permissions::STUDENTS_UPDATE,
        Permissions::INVOICES_VIEW, Permissions::INVOICES_CREATE, Permissions::PAYMENTS_CREATE,
    ];

    private function setUpStaff(bool $canCancel = true): void
    {
        $this->actingAsAdminWithPermissions([...self::STAFF, ...($canCancel ? [Permissions::INVOICES_CANCEL] : [])]);
        $this->setUpAcademicCatalog();
    }

    /** @return array{0: Enrollment, 1: Invoice} */
    private function enroll(Student $student): array
    {
        $id = $this->postJson('/api/v1/enrollments/package', [
            'student_id' => $student->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'fee_type' => 'term',
        ])->assertCreated()->json('data.id');
        $enrollment = Enrollment::query()->findOrFail($id);

        return [$enrollment, $enrollment->invoiceItems()->with('invoice')->firstOrFail()->invoice];
    }

    private function pay(Invoice $invoice, float $amount): void
    {
        $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => $amount, 'payment_method' => 'CASH'])->assertSuccessful();
        $invoice->refresh();
    }

    private function book(Student $student): Invoice
    {
        $id = $this->postJson('/api/v1/invoices', [
            'student_id' => $student->id,
            'items' => [['product_id' => Product::factory()->create(['name' => 'Word book', 'price' => 10])->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        return Invoice::query()->findOrFail($id);
    }

    private function leave(Enrollment $enrollment, array $close = [], string $status = Enrollment::STATUS_ABANDONED)
    {
        return $this->postJson("/api/v1/enrollments/{$enrollment->id}/status", [
            'status' => $status, 'reason' => 'Moved abroad', 'effective_date' => '2026-02-01',
            ...($close === [] ? [] : ['close_invoices' => array_map(fn (Invoice $i) => ['id' => $i->id, 'balance' => (float) $i->balance], $close)]),
        ]);
    }

    public function test_the_chosen_invoices_are_stopped_or_cancelled_with_the_status_and_the_rest_stay_open(): void
    {
        $this->setUpStaff();
        $student = Student::factory()->create();
        [$enrollment, $course] = $this->enroll($student);
        $this->pay($course, 5);
        [$unpaid, $kept] = [$this->book($student), $this->book($student)];

        $rows = collect($this->getJson("/api/v1/students/{$student->id}/unpaid-invoices")->assertOk()->json('data'))->keyBy('id');
        $this->assertCount(3, $rows);
        $this->assertSame([$enrollment->id], $rows[$course->id]['covers'][0]['enrollment_ids']);
        $this->assertEquals(5, $rows[$course->id]['paid_amount']);
        $this->assertSame([['name' => 'Word book', 'enrollment_ids' => null]], $rows[$unpaid->id]['covers']);

        $this->leave($enrollment, [$course, $unpaid])->assertOk()->assertJsonPath('data.status', Enrollment::STATUS_ABANDONED);

        $this->assertSame([InvoiceStatus::STOPPED, 'Moved abroad', 5.0], [$course->refresh()->status, $course->cancellation_reason, (float) $course->paid_amount]);
        $this->assertSame(InvoiceStatus::CANCELLED, $unpaid->refresh()->status);
        $this->assertSame(InvoiceStatus::ISSUED, $kept->refresh()->status);
    }

    public function test_nothing_is_saved_when_an_invoice_changed_is_someone_elses_or_is_not_allowed(): void
    {
        $this->setUpStaff();
        [$enrollment, $invoice] = $this->enroll(Student::factory()->create());
        $seen = clone $invoice;
        $this->pay($invoice, 5);
        $other = $this->book(Student::factory()->create());
        $first = $this->book($enrollment->student);

        // The first one is fine, the second was paid in the meantime: neither is closed.
        $this->leave($enrollment, [$first, $seen])->assertJsonValidationErrors('close_invoices');
        $this->leave($enrollment, [$other])->assertJsonValidationErrors('close_invoices');
        // Suspended students may come back.
        $this->leave($enrollment, [$invoice], Enrollment::STATUS_SUSPENDED)->assertJsonValidationErrors('close_invoices');

        $this->assertSame(Enrollment::STATUS_ACTIVE, $enrollment->refresh()->status);
        $this->assertSame([InvoiceStatus::ISSUED, InvoiceStatus::PARTIALLY_PAID, InvoiceStatus::ISSUED], [$first->refresh()->status, $invoice->refresh()->status, $other->refresh()->status]);
        $this->assertFalse(AuditLog::query()->whereIn('action', [AuditAction::INVOICE_CANCELLED, AuditAction::INVOICE_STOPPED])->exists());
    }

    public function test_closing_needs_the_cancel_permission_but_leaving_does_not(): void
    {
        $this->setUpStaff(canCancel: false);
        [$enrollment, $invoice] = $this->enroll(Student::factory()->create());

        $this->leave($enrollment, [$invoice])->assertForbidden();
        $this->assertSame(Enrollment::STATUS_ACTIVE, $enrollment->refresh()->status);

        $this->leave($enrollment)->assertOk();
        $this->assertSame(InvoiceStatus::ISSUED, $invoice->refresh()->status);
    }

    public function test_student_record_can_close_invoices_for_a_student_leaving_the_school_only(): void
    {
        $this->setUpStaff();
        $student = Student::factory()->create();
        [$enrollment, $invoice] = $this->enroll($student);
        $body = ['effective_date' => '2026-02-01', 'reason' => 'Moved', 'close_invoices' => [['id' => $invoice->id, 'balance' => (float) $invoice->balance]]];

        $this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'graduated', ...$body])->assertJsonValidationErrors('close_invoices');
        $this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'withdrawn', ...$body])->assertOk()->assertJsonPath('data.ended_classes', 1);
        $this->assertSame([InvoiceStatus::CANCELLED, Enrollment::STATUS_STOPPED], [$invoice->refresh()->status, $enrollment->refresh()->status]);
        $this->assertSame([], $this->getJson('/api/v1/left-owing')->json('data'));
    }

    public function test_the_list_has_who_left_and_owes_with_phones_and_leaves_out_everyone_else(): void
    {
        $this->setUpStaff();
        $left = Student::factory()->create(['phone' => '012 111 222']);
        $left->guardians()->create(['guardian_name' => 'Sok', 'guardian_type' => 'father', 'phone' => '012 333 444']);
        [$enrollment, $invoice] = $this->enroll($left);
        $book = $this->book($left);
        $this->leave($enrollment)->assertOk();

        // Studying, suspended, and left with everything paid or closed: not listed.
        $this->enroll(Student::factory()->create());
        [$suspended] = $this->enroll(Student::factory()->create());
        $this->leave($suspended, [], Enrollment::STATUS_SUSPENDED)->assertOk();
        [$paidUp, $paid] = $this->enroll(Student::factory()->create());
        $this->pay($paid, (float) $paid->balance);
        $this->leave($paidUp)->assertOk();

        $rows = $this->getJson('/api/v1/left-owing')->assertOk()->json('data');
        $this->assertSame([$left->id], array_column($rows, 'id'));
        $this->assertSame(['012 111 222', [['name' => 'Sok', 'phone' => '012 333 444']], false], [$rows[0]['phone'], $rows[0]['guardians'], $rows[0]['studying']]);
        $this->assertSame(['abandoned', '2026-02-01', 'Moved abroad'], [$rows[0]['left'][0]['status'], $rows[0]['left'][0]['date'], $rows[0]['left'][0]['reason']]);
        // Only the course's invoice: the book is for a student who is still at the school …
        $this->assertSame([$invoice->id], array_column($rows[0]['invoices'], 'id'));

        // … and counts too once they leave the school.
        $left->update(['status' => Student::STATUS_WITHDRAWN]);
        $this->assertEqualsCanonicalizing([$invoice->id, $book->id], array_column($this->getJson('/api/v1/left-owing')->json('data.0.invoices'), 'id'));

        $this->actingAsAdminWithPermissions([Permissions::STUDENTS_VIEW]);
        $this->getJson('/api/v1/left-owing')->assertForbidden();
        $this->getJson("/api/v1/students/{$left->id}/unpaid-invoices")->assertForbidden();
    }

    public function test_an_invoice_left_behind_by_an_old_transfer_follows_the_student(): void
    {
        $this->setUpStaff();
        $student = Student::factory()->create();
        [$old, $invoice] = $this->enroll($student);
        $old->forceFill(['status' => Enrollment::STATUS_DROPPED])->saveQuietly();
        [$current, $second] = $this->enroll($student);
        $second->forceFill(['status' => InvoiceStatus::CANCELLED])->saveQuietly();

        // Still studying after the transfer: not someone who left.
        $this->assertSame([], $this->getJson('/api/v1/left-owing')->json('data'));
        $this->assertSame([$current->id], $this->getJson("/api/v1/students/{$student->id}/unpaid-invoices")->json('data.0.covers.0.enrollment_ids'));

        $this->leave($current, [], Enrollment::STATUS_STOPPED)->assertOk();
        $row = $this->getJson('/api/v1/left-owing')->json('data.0');
        $this->assertSame([[$invoice->id], [$current->id]], [array_column($row['invoices'], 'id'), array_column($row['left'], 'id')]);
    }
}
