<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Academic\EnrollmentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoices > Monthly Invoice > "Next invoice": the next month's invoice for
 * a student billed monthly, priced like their first one (the course's
 * monthly fee, in the school's currency — EnrollmentService::invoiceFee()),
 * due on their Next Payment date and tied to the enrollment, so the
 * Monthly Invoice tab counts it and moves Next Payment a month on.
 */
final class MonthlyNextInvoiceService
{
    public function __construct(
        private readonly MonthlyBillingScheduleService $schedule,
        private readonly EnrollmentService $enrollments,
        private readonly InvoiceService $invoices,
    ) {}

    public function create(Enrollment $enrollment, User $actor): Invoice
    {
        return DB::connection('tenant')->transaction(function () use ($enrollment, $actor) {
            // Locked so two clicks can't bill the same month twice.
            $enrollment = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            // Studying (or ready for the exam): not stopped, finished or not started yet.
            if (! in_array($enrollment->status, [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_EXAM_READY], true)) {
                throw ValidationException::withMessages(['enrollment' => __('Only a student who is studying can be given the next monthly invoice.')]);
            }
            $loaded = $this->schedule->query()->whereKey($enrollment->getKey())->first();
            $package = $enrollment->coursePackage;
            if ($loaded === null || $package === null) {
                throw ValidationException::withMessages(['enrollment' => __('This student is not billed monthly.')]);
            }
            if ($package->product_id === null) {
                throw ValidationException::withMessages(['enrollment' => __('The course :course has no product to invoice. Set one on the course first.', ['course' => $package->name])]);
            }
            $due = $this->schedule->nextPaymentDate($loaded);
            if ($due === null) {
                throw ValidationException::withMessages(['enrollment' => __('This student has no start date.')]);
            }

            ['fee' => $fee, 'currency' => $currency] = $this->enrollments->invoiceFee($package, 'monthly', $due, 'enrollment');
            $to = Carbon::parse($due)->addMonthNoOverflow()->subDay()->toDateString();
            $class = $enrollment->schoolClass?->name;

            return $this->invoices->create([
                'student_id' => $enrollment->student_id,
                'currency' => $currency,
                'payment_type' => 'monthly',
                'due_date' => $due,
                'period_from' => $due,
                'period_to' => $to,
                'items' => [[
                    'product_id' => $package->product_id,
                    'unit_price' => $fee,
                    'description' => "Monthly fee: {$package->name}".($class ? " ({$class})" : ''),
                    'reference_type' => Enrollment::class,
                    'reference_id' => $enrollment->getKey(),
                ]],
            ], $actor);
        });
    }
}
