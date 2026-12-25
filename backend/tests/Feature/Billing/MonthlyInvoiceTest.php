<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Student;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\Concerns\HasAcademicCatalog;
use Tests\TestCase;

class MonthlyInvoiceTest extends TestCase
{
    use HasAcademicAdmin, HasAcademicCatalog, RefreshDatabase;

    public function test_a_monthly_enrollment_appears_with_a_computed_next_payment_date(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW]);
        $this->setUpAcademicCatalog();
        $student = Student::factory()->create();

        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => $student->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'enrolled_at' => '2026-08-18',
            'fee_type' => 'monthly',
        ])->assertCreated();

        $response = $this->getJson('/api/v1/monthly-invoices');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.student.id', $student->id);
        $response->assertJsonPath('data.0.course', 'MS Word 2024');
        $response->assertJsonPath('data.0.start_date', '2026-08-18');
        $response->assertJsonPath('data.0.monthly_invoices_count', 1);
        // One invoice issued so far (month 1) -> next payment one month after start.
        $response->assertJsonPath('data.0.next_payment_date', '2026-09-18');

        $enrollment = Enrollment::firstOrFail();
        $invoice = Invoice::firstOrFail();
        $response->assertJsonPath('data.0.latest_invoice_id', $invoice->id);
        $response->assertJsonPath('data.0.latest_invoice_number', $invoice->invoice_number);
        $this->assertSame($enrollment->student_id, $student->id);
    }

    public function test_the_next_payment_counts_from_the_start_study_date(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW]);
        $this->setUpAcademicCatalog();

        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => Student::factory()->create()->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'enrolled_at' => '2026-08-01',
            'start_study_on' => '2026-08-18',
            'fee_type' => 'monthly',
        ])->assertCreated();

        $this->getJson('/api/v1/monthly-invoices')->assertOk()
            ->assertJsonPath('data.0.start_date', '2026-08-18')
            ->assertJsonPath('data.0.next_payment_date', '2026-09-18');
    }

    public function test_reprinting_downloads_the_most_recently_issued_monthly_invoice_not_the_first_one(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW]);
        $this->setUpAcademicCatalog();
        $student = Student::factory()->create();

        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => $student->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'enrolled_at' => '2026-08-18',
            'fee_type' => 'monthly',
        ])->assertCreated();

        $enrollment = Enrollment::firstOrFail();
        $firstInvoice = Invoice::firstOrFail();

        // A second month's invoice, recorded later — same enrollment, same shape a real monthly billing run would produce.
        $secondInvoice = Invoice::factory()->create(['student_id' => $student->id, 'payment_type' => 'monthly']);
        InvoiceItem::factory()->create([
            'invoice_id' => $secondInvoice->id,
            'reference_type' => Enrollment::class,
            'reference_id' => $enrollment->id,
        ]);

        $response = $this->getJson('/api/v1/monthly-invoices');

        $response->assertOk();
        $response->assertJsonPath('data.0.monthly_invoices_count', 2);
        $response->assertJsonPath('data.0.latest_invoice_id', $secondInvoice->id);
        $response->assertJsonPath('data.0.latest_invoice_number', $secondInvoice->invoice_number);

        // The id the tab hands the reprint button to is a real, downloadable invoice.
        $this->get("/api/v1/invoices/{$secondInvoice->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertNotSame($firstInvoice->id, $secondInvoice->id);
    }

    public function test_a_term_enrollment_is_excluded_from_the_monthly_list(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW]);
        $this->setUpAcademicCatalog();
        $student = Student::factory()->create();

        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => $student->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'fee_type' => 'term',
        ])->assertCreated();

        $response = $this->getJson('/api/v1/monthly-invoices');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_a_student_who_completed_or_stopped_drops_off_the_monthly_list(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW]);
        $this->setUpAcademicCatalog();
        $studying = $this->enrollMonthly('2026-08-18');
        $studying->update(['status' => Enrollment::STATUS_ACTIVE]);
        $this->enrollMonthly('2026-08-18')->update(['status' => Enrollment::STATUS_COMPLETED]);
        $this->enrollMonthly('2026-08-18')->update(['status' => Enrollment::STATUS_STOPPED]);

        $this->assertSame([$studying->id], array_column($this->getJson('/api/v1/monthly-invoices')->assertOk()->json('data'), 'id'));
    }

    public function test_viewing_the_monthly_invoice_list_requires_the_invoices_view_permission(): void
    {
        $this->actingAsAdminWithPermissions([]);

        $this->getJson('/api/v1/monthly-invoices')->assertForbidden();
    }

    private function enrollMonthly(string $start): Enrollment
    {
        $this->postJson('/api/v1/enrollments/package', [
            'student_id' => Student::factory()->create()->id,
            'class_id' => $this->computerEveningClass->id,
            'course_package_id' => $this->msWordPackage->id,
            'enrolled_at' => $start,
            'fee_type' => 'monthly',
        ])->assertCreated();

        return Enrollment::query()->latest('id')->firstOrFail();
    }

    public function test_next_invoice_bills_the_next_month_and_moves_the_next_payment_on(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW, Permissions::INVOICES_CREATE]);
        $this->setUpAcademicCatalog();
        $enrollment = $this->enrollMonthly('2026-08-18');
        $enrollment->update(['status' => Enrollment::STATUS_ACTIVE]);
        $first = Invoice::query()->sole();

        $created = $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$enrollment->id]])
            ->assertCreated()->assertJsonCount(1, 'data.created')->assertJsonCount(0, 'data.failed')
            ->json('data.created.0');
        $this->assertSame('2026-09-18', $created['due_date']);

        $invoice = Invoice::query()->with('items')->findOrFail($created['invoice_id']);
        $this->assertSame('monthly', $invoice->payment_type);
        $this->assertSame(['2026-09-18', '2026-10-17'], [$invoice->period_from->toDateString(), $invoice->period_to->toDateString()]);
        $this->assertEquals((float) $first->items->sole()->unit_price, (float) $invoice->items->sole()->unit_price);
        $this->assertSame($enrollment->id, (int) $invoice->items->sole()->reference_id);

        $this->getJson('/api/v1/monthly-invoices')->assertOk()
            ->assertJsonPath('data.0.monthly_invoices_count', 2)
            ->assertJsonPath('data.0.next_payment_date', '2026-10-18')
            ->assertJsonPath('data.0.latest_invoice_id', $invoice->id);

        // Voiding it by mistake puts the next payment back.
        $invoice->update(['status' => 'VOID']);
        $this->getJson('/api/v1/monthly-invoices')->assertOk()->assertJsonPath('data.0.next_payment_date', '2026-09-18');
    }

    public function test_next_invoice_skips_a_student_who_stopped_and_still_bills_the_others(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW, Permissions::INVOICES_CREATE]);
        $this->setUpAcademicCatalog();
        $studying = $this->enrollMonthly('2026-08-18');
        $studying->update(['status' => Enrollment::STATUS_ACTIVE]);
        $stopped = $this->enrollMonthly('2026-08-20');
        $stopped->update(['status' => Enrollment::STATUS_STOPPED]);

        $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$studying->id, $stopped->id]])
            ->assertCreated()
            ->assertJsonPath('data.created.0.enrollment_id', $studying->id)
            ->assertJsonPath('data.failed.0.enrollment_id', $stopped->id);

        $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$stopped->id]])->assertUnprocessable();
    }

    public function test_next_invoice_needs_the_create_invoices_permission(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW]);
        $this->setUpAcademicCatalog();
        $enrollment = $this->enrollMonthly('2026-08-18');

        $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$enrollment->id]])->assertForbidden();
    }

    public function test_payment_details_list_each_monthly_invoice_with_its_payments(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::ENROLLMENTS_CREATE, Permissions::INVOICES_VIEW, Permissions::INVOICES_CREATE]);
        $this->setUpAcademicCatalog();
        $enrollment = $this->enrollMonthly('2026-08-18');
        $enrollment->update(['status' => Enrollment::STATUS_ACTIVE]);
        $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$enrollment->id]])->assertCreated();
        $voided = $this->postJson('/api/v1/monthly-invoices/next', ['enrollment_ids' => [$enrollment->id]])->assertCreated()->json('data.created.0.invoice_id');
        Invoice::query()->whereKey($voided)->update(['status' => 'VOID']);

        $data = $this->getJson("/api/v1/monthly-invoices/{$enrollment->id}/payments")->assertOk()->json('data');

        $this->assertSame('2026-08-18', $data['start_date']);
        $this->assertSame([1, 2, null], array_column($data['invoices'], 'month'));
        $this->assertSame('2026-09-18', $data['invoices'][1]['due_date']);
        // Month 1 (made at enrollment) is due on the start date, for one month.
        $this->assertSame(['2026-08-18', '2026-08-18', '2026-09-17'], [$data['invoices'][0]['due_date'], $data['invoices'][0]['period_from'], $data['invoices'][0]['period_to']]);

        // An older first invoice without them still shows them, worked out from the start date.
        Invoice::query()->whereKey($data['invoices'][0]['id'])->update(['due_date' => null, 'period_from' => null, 'period_to' => null]);
        $first = $this->getJson("/api/v1/monthly-invoices/{$enrollment->id}/payments")->json('data.invoices.0');
        $this->assertSame(['2026-08-18', '2026-08-18', '2026-09-17'], [$first['due_date'], $first['period_from'], $first['period_to']]);
        $this->assertSame('VOID', $data['invoices'][2]['status']);
        $currency = $data['invoices'][0]['currency'];
        $this->assertEquals($data['invoices'][0]['total'] + $data['invoices'][1]['total'], $data['totals'][$currency]['total']);
    }
}
