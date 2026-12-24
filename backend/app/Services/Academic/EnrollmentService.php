<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\ClassroomTable;
use App\Models\CoursePackage;
use App\Models\Enrollment;
use App\Models\EnrollmentStatusHistory;
use App\Models\EnrollmentTransferHistory;
use App\Models\Invoice;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\Billing\StudentLimit;
use App\Services\Billing\CurrencyConversionService;
use App\Services\Billing\DiscountCodeService;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\MonthlyBillingScheduleService;
use App\Services\Billing\PaymentService;
use App\Support\Audit\AuditAction;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\PaymentMethod;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The package-based enrollment path: Student + Class + Course Package ->
 * Enrollment + Invoice + InvoiceItem (+ optional Payment), all in one
 * transaction. Calls the existing, unmodified InvoiceService::create()/
 * PaymentService::record() — the InvoiceItem's reference_type/reference_id
 * (already a first-class column on that model) point back at the
 * Enrollment, which is all AcademicReportService needs to answer "why was
 * this student charged $X?".
 *
 * The fee is server-computed from the package's `fee_type` tier
 * (monthly/term/video/monthly_online/term_online) at the moment of
 * enrollment; nothing here accepts a fee/total from the caller. A discount
 * amount/reason IS caller-supplied (there's no catalog value to derive it
 * from), capped server-side at the fee. `received_amount` — how much cash
 * was actually handed over, which can legitimately exceed what's owed — is
 * also caller-supplied, but the `Payment` actually recorded is capped at
 * the invoice total; any excess is "change" the cashier hands back and is
 * never persisted as paid.
 *
 * The invoice is always billed in the school's own `default_currency`, not
 * the package's — a package priced in USD still produces a Riel invoice for
 * a Riel school, converted at the rate in effect on the enrollment date (see
 * CurrencyConversionService). `discount_price`/`received_amount` are taken
 * as already being in that same target currency (the enrollment form shows
 * and collects them that way) — only the package's own fee needs converting.
 */
final class EnrollmentService
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly CurrencyConversionService $currencyConversion,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly DiscountCodeService $discountCodes,
    ) {}

    /**
     * The fee this enrollment's invoice charges: the package's `fee_type`
     * tier, converted to the school's own currency at the rate in effect on
     * $date (see the class docblock).
     *
     * @return array{fee: float, currency: string}
     */
    public function invoiceFee(CoursePackage $package, string $feeType, string $date, string $field = 'course_package_id'): array
    {
        $fee = (float) $package->{'fee_'.$feeType};
        $invoiceCurrency = $this->context->getOrFail()->default_currency;

        if ($package->currency !== $invoiceCurrency) {
            $rate = $this->currencyConversion->rateForDate($date);

            if ($rate === null) {
                throw ValidationException::withMessages([
                    $field => "This school bills in {$invoiceCurrency}, but no exchange rate has been entered yet to convert this course's {$package->currency} price. Add one under Currency Rates first.",
                ]);
            }

            $fee = $this->currencyConversion->convert($fee, $package->currency, $invoiceCurrency, $rate);
            $fee = $invoiceCurrency === Tenant::CURRENCY_KHR ? round($fee) : round($fee, 2);
        }

        return ['fee' => $fee, 'currency' => $invoiceCurrency];
    }

    /**
     * `discount_code`: a code from Invoices > Discount codes. It replaces any
     * typed discount_price/discount_reason, and its use is recorded.
     *
     * @param  array{student_id:int, class_id:int, course_package_id:int, fee_type:string, table_id?:int|null, enrolled_at?:string, discount_price?:float|null, discount_reason?:string|null, discount_code?:string|null, received_amount?:float|null, payment_method?:string|null}  $data
     */
    public function enrollInPackage(array $data, User $actor): Enrollment
    {
        return DB::connection('tenant')->transaction(function () use ($data, $actor) {
            /** @var SchoolClass $class */
            $class = SchoolClass::query()->with('academicProgram')->findOrFail($data['class_id']);
            /** @var CoursePackage $package */
            $package = CoursePackage::query()->with('product')->findOrFail($data['course_package_id']);

            $this->assertEnrollable($class, $package);

            if ($class->isCompanyClass()) {
                throw ValidationException::withMessages([
                    'class_id' => __('This class is paid by a company. Use Add students to class instead — its students get no invoice of their own.'),
                ]);
            }

            $this->assertNotAlreadyEnrolled((int) $data['student_id'], $package);
            // The plan's student limit (back office billing, 5d).
            app(StudentLimit::class)->assertRoomFor((int) $data['student_id']);

            $feeType = $data['fee_type'];
            $enrolledAt = $data['enrolled_at'] ?? now()->toDateString();
            $startOn = $data['start_study_on'] ?? $enrolledAt;

            // Course packages are priced in whatever currency they were set
            // up in (almost always USD), but the invoice this enrollment
            // produces is always billed in the SCHOOL's own currency — a
            // Riel school's staff types the discount/received amount in
            // Riel (see EnrollmentPackageForm.vue), so the fee they're
            // comparing against has to already be in Riel too.
            ['fee' => $fee, 'currency' => $invoiceCurrency] = $this->invoiceFee($package, $feeType, $enrolledAt);

            $discount = (float) ($data['discount_price'] ?? 0);
            $discountReason = $data['discount_reason'] ?? null;
            $code = null;
            if (filled($data['discount_code'] ?? null)) {
                // Locked while the enrollment is saved.
                ['code' => $code, 'amount' => $discount] = $this->discountCodes->quote(
                    (string) $data['discount_code'], (int) $data['student_id'], $fee, $invoiceCurrency, lock: true,
                );
                $discountReason = $this->discountCodes->reasonFor($code);
            }

            $enrollment = Enrollment::query()->create([
                'student_id' => $data['student_id'],
                'class_id' => $class->getKey(),
                'table_id' => $data['table_id'] ?? null,
                'course_package_id' => $package->getKey(),
                'academic_program_id' => $class->academic_program_id,
                'enrolled_at' => $enrolledAt,
                'start_study_on' => $startOn,
                'enrollments_code' => $this->generateEnrollmentCode($data['student_id']),
                'status' => $this->statusForStart($startOn),
            ]);

            // A monthly fee bills month 1: due on the start date, covering one month from it.
            $monthly = $feeType === 'monthly';
            $invoice = $this->invoices->create([
                'student_id' => $enrollment->student_id,
                'currency' => $invoiceCurrency,
                'discount' => $discount,
                'discount_reason' => $discountReason,
                'payment_type' => $feeType,
                'due_date' => $monthly ? $startOn : null,
                'period_from' => $monthly ? $startOn : null,
                'period_to' => $monthly ? Carbon::parse($startOn)->addMonthNoOverflow()->subDay()->toDateString() : null,
                'items' => [[
                    'product_id' => $package->product_id,
                    'unit_price' => $fee,
                    'description' => "Enrollment: {$package->name} ({$class->name})",
                    'reference_type' => Enrollment::class,
                    'reference_id' => $enrollment->getKey(),
                ]],
            ], $actor);

            if ($code !== null) {
                $this->discountCodes->redeem($code, (int) $enrollment->student_id, $invoice, (int) $enrollment->getKey(), $discount, $actor);
            }

            $receivedAmount = (float) ($data['received_amount'] ?? 0);
            if ($receivedAmount > 0) {
                $this->payments->record($invoice, [
                    'amount' => min($receivedAmount, (float) $invoice->total),
                    'payment_method' => $data['payment_method'] ?? PaymentMethod::CASH,
                    'payment_date' => $enrolledAt,
                ], $actor);
                $invoice->refresh();
            }

            $enrollment->load(['student', 'schoolClass', 'table', 'coursePackage', 'academicProgram']);

            // Transient — never persisted, just carried through to
            // EnrollmentResource so the admin UI can offer "Save and Print"
            // (jump straight to this invoice) without a second round trip.
            // invoice_number rides along too so the frontend can go straight
            // to downloading the PDF instead of fetching the invoice first
            // just to learn its own number.
            $enrollment->setAttribute('invoice_id', $invoice->getKey());
            $enrollment->setAttribute('invoice_number', $invoice->invoice_number);

            $this->audit->log(
                AuditAction::ENROLLMENT_INVOICED,
                'Enrollments',
                $enrollment,
                new: ['invoice_id' => $invoice->getKey(), 'invoice_number' => $invoice->invoice_number, 'fee' => $fee, 'currency' => $invoiceCurrency],
                description: "Enrolled {$enrollment->student->auditDisplayName()} in {$class->name} — {$package->name} ({$fee} {$invoiceCurrency}), invoice {$invoice->invoice_number}",
                actor: $actor,
            );

            return $enrollment;
        });
    }

    /**
     * Enrollments > Add students to class: many students into one company
     * class (Billing > Companies) and course, with NO invoices — the company
     * pays one total for the whole class, invoiced separately. All or
     * nothing: any student that fails rolls the whole batch back, and every
     * failure is reported against its own row (students.{i}.student_id /
     * students.{i}.table_id) so staff can fix them all in one go.
     *
     * @param  array{class_id:int, course_package_id:int, enrolled_at?:string|null, students:list<array{student_id:int, table_id?:int|null}>}  $data
     * @return list<Enrollment>
     */
    public function enrollClassBatch(array $data, User $actor): array
    {
        return DB::connection('tenant')->transaction(function () use ($data, $actor) {
            /** @var SchoolClass $class */
            $class = SchoolClass::query()->with('company')->findOrFail($data['class_id']);
            /** @var CoursePackage $package */
            $package = CoursePackage::query()->findOrFail($data['course_package_id']);

            $this->assertEnrollable($class, $package);

            if (! $class->isCompanyClass()) {
                throw ValidationException::withMessages([
                    'class_id' => __('Only a class paid by a company can take many students at once. Set its company on the class first, or enroll students one at a time so each gets an invoice.'),
                ]);
            }

            $enrolledAt = $data['enrolled_at'] ?? now()->toDateString();
            $startOn = $data['start_study_on'] ?? $enrolledAt;

            // Tables in this class's room, and the ones already held.
            $roomTables = $class->classroom_id === null
                ? collect()
                : ClassroomTable::query()->where('classroom_id', $class->classroom_id)->get(['id', 'name', 'allow_many_students'])->keyBy('id');
            $takenTableIds = Enrollment::query()
                ->where('class_id', $class->getKey())
                ->where('status', Enrollment::TABLE_HOLDING_STATUS)
                ->whereNotNull('table_id')
                ->pluck('table_id')->map(fn ($id) => (int) $id)->all();

            $errors = [];
            $enrollments = [];

            foreach (array_values($data['students']) as $i => $row) {
                $studentId = (int) $row['student_id'];
                $tableId = isset($row['table_id']) ? (int) $row['table_id'] : null;

                if ($roomTables->isNotEmpty()) {
                    $table = $tableId === null ? null : $roomTables->get($tableId);

                    if ($table === null) {
                        $errors["students.{$i}.table_id"] = [$tableId === null ? __('Pick a table for this class.') : __("This table does not belong to the selected class's room.")];

                        continue;
                    }

                    if (! $table->allow_many_students && in_array($tableId, $takenTableIds, true)) {
                        $errors["students.{$i}.table_id"] = [__('This table is already taken in this class.')];

                        continue;
                    }
                } else {
                    $tableId = null;
                }

                try {
                    $this->assertNotAlreadyEnrolled($studentId, $package);
                    app(StudentLimit::class)->assertRoomFor($studentId);
                } catch (ValidationException $e) {
                    $errors["students.{$i}.student_id"] = [collect($e->errors())->flatten()->first()];

                    continue;
                }

                $enrollments[] = Enrollment::query()->create([
                    'student_id' => $studentId,
                    'class_id' => $class->getKey(),
                    'table_id' => $tableId,
                    'course_package_id' => $package->getKey(),
                    'academic_program_id' => $class->academic_program_id,
                    'enrolled_at' => $enrolledAt,
                    'start_study_on' => $startOn,
                    'enrollments_code' => $this->generateEnrollmentCode($studentId),
                    'status' => $this->statusForStart($startOn),
                ]);

                if ($tableId !== null) {
                    $takenTableIds[] = $tableId;
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $this->audit->log(
                AuditAction::ENROLLMENT_CLASS_BATCH,
                'Enrollments',
                $class,
                new: ['company_id' => $class->company_id, 'course_package_id' => $package->getKey(), 'students' => count($enrollments)],
                description: 'Added '.count($enrollments)." students to {$class->name} — {$package->name}, paid by {$class->company?->name}",
                actor: $actor,
            );

            foreach ($enrollments as $enrollment) {
                $enrollment->load(['student', 'schoolClass', 'table', 'coursePackage', 'academicProgram']);
            }

            return $enrollments;
        });
    }

    /**
     * The "manage status and history" menu — every transition writes an
     * EnrollmentStatusHistory row, and the reason/date (when required — see
     * Enrollment::STATUSES_REQUIRING_REASON) is also denormalized onto the
     * enrollment itself for quick display. Distinct from cancel() below,
     * which collapses to STATUS_DROPPED — that stays internal bookkeeping,
     * never a choice made through here. (Rows transferred before transfers
     * became in-place updates are also STATUS_DROPPED.)
     *
     * The start study date goes with the status: Not started needs one later
     * than today ($startStudyOn, else the one saved), or startDue() would
     * turn it back to Studying that night; Studying before it came means
     * they start today.
     */
    public function changeStatus(Enrollment $enrollment, string $status, ?string $reason, ?string $effectiveDate, User $actor, ?string $startStudyOn = null): Enrollment
    {
        return DB::connection('tenant')->transaction(function () use ($enrollment, $status, $reason, $effectiveDate, $actor, $startStudyOn) {
            /** @var Enrollment $enrollment */
            $enrollment = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($enrollment->status === Enrollment::STATUS_DROPPED) {
                throw ValidationException::withMessages(['status' => 'This enrollment was closed by a cancellation or transfer and can no longer be managed here.']);
            }

            // Back into a counted status: the plan's student limit applies (back office billing, 5d).
            if (in_array($status, StudentLimit::COUNTED, true) && ! in_array($enrollment->status, StudentLimit::COUNTED, true)) {
                app(StudentLimit::class)->assertRoomFor((int) $enrollment->student_id, (int) $enrollment->getKey());
            }

            $changes = ['status' => $status, ...$this->startDateForStatus($enrollment, $status, $startStudyOn)];

            $this->recordStatus($enrollment, $enrollment->status, $status, $reason, $effectiveDate, $actor);

            // Returning to Studying: their table may have gone to someone
            // else while they weren't holding it (see
            // Enrollment::TABLE_HOLDING_STATUS) — clear it rather than seat
            // two students at one table; staff pick a new one afterwards.
            if ($status === Enrollment::TABLE_HOLDING_STATUS && $enrollment->table_id !== null && ! ClassroomTable::allowsMany($enrollment->table_id)) {
                $tableTaken = Enrollment::query()
                    ->where('class_id', $enrollment->class_id)
                    ->where('table_id', $enrollment->table_id)
                    ->where('status', Enrollment::TABLE_HOLDING_STATUS)
                    ->whereKeyNot($enrollment->getKey())
                    ->exists();

                if ($tableTaken) {
                    $changes['table_id'] = null;
                    // The seat change is history too.
                    EnrollmentTransferHistory::query()->create([
                        'enrollment_id' => $enrollment->getKey(),
                        'from_class_id' => $enrollment->class_id,
                        'to_class_id' => $enrollment->class_id,
                        'from_table_id' => $enrollment->table_id,
                        'to_table_id' => null,
                        'from_course_package_id' => $enrollment->course_package_id,
                        'to_course_package_id' => $enrollment->course_package_id,
                        'changed_by' => $actor->getKey(),
                    ]);
                }
            }

            $enrollment->auditReason = $reason;
            $enrollment->update($changes);

            return $enrollment;
        });
    }

    /**
     * The start study date a status chosen by staff brings with it — see
     * changeStatus(). Empty when it stays as it is.
     *
     * @return array{start_study_on?: string}
     */
    private function startDateForStatus(Enrollment $enrollment, string $status, ?string $startStudyOn): array
    {
        $today = $this->schoolToday();
        $enrolledOn = (string) $enrollment->enrolled_at?->toDateString();
        $saved = (string) $enrollment->start_study_on?->toDateString();

        if ($status === Enrollment::STATUS_NOT_STARTED) {
            $start = $startStudyOn ?? $saved;

            if ($start <= $today) {
                throw ValidationException::withMessages(['start_study_on' => __('Choose a start study date later than today for a student who has not started.')]);
            }
            if ($start < $enrolledOn) {
                throw ValidationException::withMessages(['start_study_on' => __('The start study date cannot be before the enrollment date (:date).', ['date' => Carbon::parse($enrolledOn)->format('d-m-Y')])]);
            }

            return ['start_study_on' => $start];
        }

        if ($status === Enrollment::STATUS_ACTIVE && $saved > $today) {
            return ['start_study_on' => max($today, $enrolledOn)];
        }

        return [];
    }

    /** Today in the school's own timezone (Y-m-d). */
    public function schoolToday(): string
    {
        return Carbon::now(app(TenantContext::class)->get()?->timezone ?: 'Asia/Phnom_Penh')->toDateString();
    }

    /** Studying from the start study date on; Not started before it. */
    public function statusForStart(string|\DateTimeInterface|null $startOn): string
    {
        $start = $startOn instanceof \DateTimeInterface ? $startOn->format('Y-m-d') : (string) $startOn;

        return $start !== '' && $start > $this->schoolToday() ? Enrollment::STATUS_NOT_STARTED : Enrollment::STATUS_ACTIVE;
    }

    /**
     * Edit enrollment changed the start study date: while the enrollment is
     * still Not started or Studying, its status follows the new date.
     */
    public function followStartDate(Enrollment $enrollment, ?User $actor): void
    {
        $from = (string) $enrollment->status;
        if (! in_array($from, [Enrollment::STATUS_NOT_STARTED, Enrollment::STATUS_ACTIVE], true)) {
            return;
        }

        $to = $this->statusForStart($enrollment->start_study_on);
        if ($to === Enrollment::STATUS_ACTIVE && $from !== $to) {
            $this->startStudying($enrollment, $actor, 'Start study date reached');
        } elseif ($from !== $to) {
            $this->setStatus($enrollment, $to, 'Start study date moved later', $actor);
        }
    }

    /**
     * Every Not started enrollment whose start study date has come turns
     * Studying (run daily by enrollments:start-due, in each school).
     */
    public function startDue(): int
    {
        $started = 0;
        Enrollment::query()
            ->where('status', Enrollment::STATUS_NOT_STARTED)
            ->whereNotNull('start_study_on')
            ->whereDate('start_study_on', '<=', $this->schoolToday())
            ->orderBy('id')
            ->each(function (Enrollment $enrollment) use (&$started) {
                DB::connection('tenant')->transaction(fn () => $this->startStudying($enrollment, null, 'Start study date reached'));
                $started++;
            });

        return $started;
    }

    /**
     * Not started → Studying. Their table was not held while they had not
     * started (Enrollment::TABLE_HOLDING_STATUS): if someone took it in the
     * meantime it is cleared, and staff pick a new one.
     */
    private function startStudying(Enrollment $enrollment, ?User $actor, string $reason): void
    {
        $changes = ['status' => Enrollment::STATUS_ACTIVE];

        if ($enrollment->table_id !== null && ! ClassroomTable::allowsMany($enrollment->table_id)) {
            $taken = Enrollment::query()
                ->where('class_id', $enrollment->class_id)
                ->where('table_id', $enrollment->table_id)
                ->where('status', Enrollment::TABLE_HOLDING_STATUS)
                ->whereKeyNot($enrollment->getKey())
                ->exists();

            if ($taken) {
                $changes['table_id'] = null;
                EnrollmentTransferHistory::query()->create([
                    'enrollment_id' => $enrollment->getKey(),
                    'from_class_id' => $enrollment->class_id,
                    'to_class_id' => $enrollment->class_id,
                    'from_table_id' => $enrollment->table_id,
                    'to_table_id' => null,
                    'from_course_package_id' => $enrollment->course_package_id,
                    'to_course_package_id' => $enrollment->course_package_id,
                    'changed_by' => $actor?->getKey(),
                ]);
            }
        }

        $this->recordStatus($enrollment, (string) $enrollment->status, Enrollment::STATUS_ACTIVE, $reason, (string) $enrollment->start_study_on?->toDateString(), $actor);
        $enrollment->update($changes);
    }

    /**
     * Writes one status history row (from → to). Every place that changes an
     * enrollment's status calls this, so the history is complete; nothing is
     * written when the status does not actually change.
     */
    public function recordStatus(Enrollment $enrollment, string $from, string $to, ?string $reason, ?string $effectiveDate, ?User $actor): void
    {
        if ($from === $to) {
            return;
        }

        EnrollmentStatusHistory::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'effective_date' => $effectiveDate,
            'changed_by' => $actor?->getKey(),
        ]);
    }

    /**
     * Sets a new status and writes its history row — for the automatic
     * changes (an exam result completing the course).
     */
    public function setStatus(Enrollment $enrollment, string $to, ?string $reason, ?User $actor): void
    {
        $from = (string) $enrollment->status;
        if ($from === $to) {
            return;
        }
        $this->recordStatus($enrollment, $from, $to, $reason, now()->toDateString(), $actor);
        $enrollment->update(['status' => $to]);
    }

    public function cancel(Enrollment $enrollment, string $reason, User $actor): Enrollment
    {
        return DB::connection('tenant')->transaction(function () use ($enrollment, $reason, $actor) {
            /** @var Enrollment $enrollment */
            $enrollment = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($enrollment->status === Enrollment::STATUS_DROPPED) {
                throw ValidationException::withMessages(['status' => 'This enrollment is already dropped.']);
            }

            $this->recordStatus($enrollment, $enrollment->status, Enrollment::STATUS_DROPPED, $reason, now()->toDateString(), $actor);
            $enrollment->auditReason = $reason;
            $enrollment->update(['status' => Enrollment::STATUS_DROPPED]);
            // A discount code used on it may be used again.
            $this->discountCodes->releaseForEnrollment((int) $enrollment->getKey());

            return $enrollment;
        });
    }

    /**
     * Moves an active enrollment to a different class/table, updating the
     * same row in place (see recordTransfer()) — no re-billing, no new
     * enrollment code; the before/after goes to EnrollmentTransferHistory.
     * A package-based
     * enrollment may only transfer to a class in the same program (a class
     * is just a schedule/room/teacher — it doesn't need to "offer" the
     * package); the legacy book path has no program concept to validate
     * against and is allowed to move freely, same as it always could.
     *
     * Passing $newPackage (different from the enrollment's current one)
     * additionally changes the COURSE, not just the room/schedule, and
     * recomputes the fee from its $feeType tier — but only while nothing has
     * been paid yet (Enrollment::isPaid()). A paid enrollment may still move
     * to a different class/room of the *same* course; changing the course
     * itself at that point would need a refund/re-invoice, not a transfer.
     *
     * $anyProgram (a student's approved class change request, which may pick
     * any open class): skip the same-program check — only the class moves,
     * the course and fee stay. $history adds `start_date` /
     * `class_change_request_id` to the history row.
     *
     * @param  array{start_date?: string|null, class_change_request_id?: int|null}  $history
     */
    public function transferClass(
        Enrollment $enrollment,
        SchoolClass $newClass,
        User $actor,
        ?int $tableId = null,
        ?CoursePackage $newPackage = null,
        ?string $feeType = null,
        bool $anyProgram = false,
        array $history = [],
    ): Enrollment {
        return DB::connection('tenant')->transaction(function () use ($enrollment, $newClass, $actor, $tableId, $newPackage, $feeType, $anyProgram, $history) {
            /** @var Enrollment $enrollment */
            $enrollment = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($enrollment->status !== Enrollment::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['status' => 'Only an active enrollment can be transferred.']);
            }

            // A company class holds only that company's students (paid in one
            // total), never students paying for themselves — so a move stays
            // within the same payer.
            $fromCompanyId = SchoolClass::query()->whereKey($enrollment->class_id)->value('company_id');
            if ((int) $fromCompanyId !== (int) $newClass->company_id) {
                throw ValidationException::withMessages(['class_id' => __('A student can only move between classes paid the same way — both by the same company, or both by the students themselves.')]);
            }

            $changingCourse = $newPackage !== null && (int) $newPackage->getKey() !== (int) $enrollment->course_package_id;

            if ($changingCourse) {
                if ($enrollment->isPaid()) {
                    throw ValidationException::withMessages(['course_package_id' => 'This enrollment has already been paid — the course cannot be changed, but the class can.']);
                }

                if ($newClass->academic_program_id === null || (int) $newClass->academic_program_id !== (int) $newPackage->academic_program_id) {
                    throw ValidationException::withMessages(['class_id' => "The target class does not belong to the selected course's program."]);
                }

                $resolvedFeeType = $feeType ?? 'monthly';
                $feeColumn = 'fee_'.$resolvedFeeType;

                if ($newPackage->{$feeColumn} === null) {
                    throw ValidationException::withMessages(['fee_type' => 'This course does not offer the selected fee type.']);
                }

                $packageId = $newPackage->getKey();
                $programId = $newPackage->academic_program_id;
            } else {
                if ($enrollment->course_package_id !== null && ! $anyProgram) {
                    if ($newClass->academic_program_id === null || (int) $newClass->academic_program_id !== (int) $enrollment->academic_program_id) {
                        throw ValidationException::withMessages(['class_id' => "The target class does not belong to this enrollment's program."]);
                    }
                }

                $packageId = $enrollment->course_package_id;
                $programId = $enrollment->academic_program_id;
            }

            $enrollment->auditTransferToClass = $newClass->name;

            $this->recordTransfer($enrollment, [
                'class_id' => $newClass->getKey(),
                'table_id' => $tableId,
                'course_package_id' => $packageId,
                'academic_program_id' => $programId,
            ], $actor, $history);

            // A new course comes with the fee type picked for it; keep it on
            // the enrollment's (unpaid) invoice so term/monthly lists see it.
            if ($changingCourse && $feeType !== null) {
                Invoice::query()
                    ->whereHas('items', fn ($q) => $q->where('reference_type', Enrollment::class)->where('reference_id', $enrollment->getKey()))
                    ->update(['payment_type' => $feeType]);
            }

            return $enrollment->load(['student', 'schoolClass', 'table', 'coursePackage']);
        });
    }

    /**
     * Reseats a student within their current class — see
     * EnrollmentController::changeTable(). Same in-place update + history
     * row as transferClass(), just without the class/course checks.
     */
    public function changeTable(Enrollment $enrollment, ?int $tableId, User $actor): Enrollment
    {
        return DB::connection('tenant')->transaction(function () use ($enrollment, $tableId, $actor) {
            /** @var Enrollment $enrollment */
            $enrollment = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            $this->recordTransfer($enrollment, ['table_id' => $tableId], $actor);

            return $enrollment;
        });
    }

    /**
     * Applies a class/table/course change to the enrollment itself and logs
     * the before/after in EnrollmentTransferHistory. The enrollment keeps its
     * id, code, enrolled_at, invoices and attendance — only these columns
     * move. A no-op (nothing actually different) writes no history row.
     *
     * @param  array{class_id?:int, table_id?:int|null, course_package_id?:int|null, academic_program_id?:int|null}  $changes
     * @param  array{start_date?: string|null, class_change_request_id?: int|null}  $history
     */
    private function recordTransfer(Enrollment $enrollment, array $changes, User $actor, array $history = []): void
    {
        $enrollment->fill($changes);

        if (! $enrollment->isDirty(['class_id', 'table_id', 'course_package_id'])) {
            return;
        }

        EnrollmentTransferHistory::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'from_class_id' => $enrollment->getOriginal('class_id'),
            'to_class_id' => $enrollment->class_id,
            'from_table_id' => $enrollment->getOriginal('table_id'),
            'to_table_id' => $enrollment->table_id,
            'from_course_package_id' => $enrollment->getOriginal('course_package_id'),
            'to_course_package_id' => $enrollment->course_package_id,
            'start_date' => $history['start_date'] ?? null,
            'class_change_request_id' => $history['class_change_request_id'] ?? null,
            'changed_by' => $actor->getKey(),
        ]);

        $enrollment->save();
    }

    /**
     * `{student_code}-{NN}`, e.g. a student `NTS-000008`'s first enrollment
     * is `NTS-000008-01`, second is `NTS-000008-02` — every new Enrollment
     * row advances the sequence (a transfer keeps its code — see
     * transferClass()).
     * Locking the student row (not just relying on the caller's own
     * transaction) is what makes two concurrent enrollments for the same
     * student serialize instead of racing to the same sequence number.
     *
     * The next number is the highest suffix already used, not a row count —
     * a student whose enrollment history has a gap (any row created outside
     * this method, or removed) would otherwise have `count()+1` collide with
     * a code that already exists, which fails the whole enrollment with a
     * raw unique-constraint 500 instead of just skipping the taken number.
     */
    /**
     * A student moved up a grade (or kept in it) by Promote students
     * (docs/academics/school-setup.md): enrolled in the new class with no
     * course package and no invoice — the school bills the new year itself.
     */
    public function enrollForPromotion(int $studentId, SchoolClass $class): Enrollment
    {
        $enrollment = Enrollment::query()->create([
            'student_id' => $studentId,
            'class_id' => $class->getKey(),
            'academic_program_id' => $class->academic_program_id,
            'enrolled_at' => now()->toDateString(),
            'enrollments_code' => $this->generateEnrollmentCode($studentId),
            'status' => Enrollment::STATUS_ACTIVE,
        ]);

        // The Auditable trait records the new enrollment.
        return $enrollment;
    }

    /**
     * A student who pays by month finished a course (scored, or Not Exam) and
     * goes on studying a new one: a new enrollment in the same class and
     * table, with its own (next) Enrollment Code, starting on $startOn. The
     * monthly billing carries on with it — the same cycle start date and
     * the months already billed (MonthlyBillingScheduleService) — so Next
     * invoice and Details follow the new course. The old enrollment is
     * marked Completed if it isn't already. No invoice is made here: the
     * month already paid covers the new course too.
     */
    public function continueMonthly(Enrollment $old, int $coursePackageId, string $startOn, User $actor): Enrollment
    {
        return DB::connection('tenant')->transaction(function () use ($old, $coursePackageId, $startOn, $actor) {
            /** @var Enrollment $old */
            $old = Enrollment::query()->whereKey($old->getKey())->lockForUpdate()->firstOrFail();
            if ($old->continuation()->exists()) {
                throw ValidationException::withMessages(['enrollment_id' => __('This student has already gone on to another course.')]);
            }
            if (! in_array($old->status, [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_EXAM_READY, Enrollment::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages(['enrollment_id' => __('Only a studying or completed student can go on to a new course.')]);
            }
            $monthsBilled = (int) $old->invoiceItems()
                ->whereHas('invoice', fn ($q) => MonthlyBillingScheduleService::counted($q))
                ->count() + (int) $old->billing_months_before;
            if ($monthsBilled === 0) {
                throw ValidationException::withMessages(['enrollment_id' => __('Only a student who pays by month can go on to a new course here.')]);
            }

            /** @var SchoolClass $class */
            $class = SchoolClass::query()->findOrFail($old->class_id);
            /** @var CoursePackage $package */
            $package = CoursePackage::query()->findOrFail($coursePackageId);
            $this->assertEnrollable($class, $package);

            if ($old->status !== Enrollment::STATUS_COMPLETED) {
                $this->setStatus($old, Enrollment::STATUS_COMPLETED, __('Went on to :course', ['course' => $package->name]), $actor);
            }
            $this->assertNotAlreadyEnrolled((int) $old->student_id, $package);

            $new = Enrollment::query()->create([
                'student_id' => $old->student_id,
                'class_id' => $old->class_id,
                'table_id' => $old->table_id,
                'course_package_id' => $package->getKey(),
                'academic_program_id' => $class->academic_program_id,
                'enrolled_at' => now()->toDateString(),
                'start_study_on' => $startOn,
                'enrollments_code' => $this->generateEnrollmentCode((int) $old->student_id),
                'status' => $this->statusForStart($startOn),
                'continues_enrollment_id' => $old->getKey(),
                'billing_start_on' => ($old->billing_start_on ?? $old->studyStart())?->toDateString(),
                'billing_months_before' => $monthsBilled,
            ]);

            $new->load(['student', 'schoolClass', 'coursePackage']);
            $this->audit->log(
                AuditAction::ENROLLMENT_CONTINUED,
                'Enrollments',
                $new,
                new: ['continues_enrollment_id' => $old->getKey(), 'course_package_id' => $package->getKey(), 'start_study_on' => $startOn],
                description: "{$new->student->auditDisplayName()} went on from {$old->enrollments_code} to {$package->name} ({$new->enrollments_code}) in {$class->name}",
                actor: $actor,
            );

            return $new;
        });
    }

    private function generateEnrollmentCode(int $studentId): string
    {
        $student = Student::query()->whereKey($studentId)->lockForUpdate()->firstOrFail();

        $lastSequence = Enrollment::query()
            ->where('student_id', $studentId)
            ->pluck('enrollments_code')
            ->filter()
            ->map(fn (string $code) => (int) Str::afterLast($code, '-'))
            ->max() ?? 0;

        return sprintf('%s-%02d', $student->student_code, $lastSequence + 1);
    }

    /**
     * One student, one open enrollment per course — a second row for the same
     * course is how duplicate enrollments (and payments landing on the wrong
     * row) happened before. Moving class/table/course goes through
     * transferClass(), and a stopped/suspended student coming back goes
     * through changeStatus(); only a finished one (completed, abandoned,
     * dropped) may be enrolled into the same course again, e.g. a retake.
     *
     * Locks the student row first so two simultaneous submits of the same
     * enrollment form serialize instead of both passing this check.
     */
    private function assertNotAlreadyEnrolled(int $studentId, CoursePackage $package): void
    {
        Student::query()->whereKey($studentId)->lockForUpdate()->firstOrFail();

        $existing = Enrollment::query()
            ->where('student_id', $studentId)
            ->where('course_package_id', $package->getKey())
            ->whereIn('status', [
                Enrollment::STATUS_NOT_STARTED, Enrollment::STATUS_ACTIVE, Enrollment::STATUS_EXAM_READY,
                Enrollment::STATUS_SUSPENDED, Enrollment::STATUS_STOPPED,
            ])
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'course_package_id' => "This student is already enrolled in {$package->name} ({$existing->enrollments_code}, status: {$existing->status}). Use Change Class to move them, or Change Status to bring them back, instead of enrolling again.",
            ]);
        }
    }

    private function assertEnrollable(SchoolClass $class, CoursePackage $package): void
    {
        if (! $package->is_active) {
            throw ValidationException::withMessages(['course_package_id' => 'This package is not active.']);
        }

        if ($class->academic_program_id === null) {
            throw ValidationException::withMessages(['class_id' => 'This class is not linked to a program and cannot be enrolled into via package registration.']);
        }

        if ((int) $package->academic_program_id !== (int) $class->academic_program_id) {
            throw ValidationException::withMessages(['course_package_id' => "This package does not belong to the class's program."]);
        }
    }
}
