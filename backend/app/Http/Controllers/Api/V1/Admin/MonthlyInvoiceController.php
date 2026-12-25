<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MonthlyInvoiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\MonthlyBillingScheduleService;
use App\Services\Billing\MonthlyNextInvoiceService;
use App\Support\Billing\InvoiceStatus;
use App\Support\Query\ApiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * The "Monthly Invoice" tab on the Invoices page: one row per enrollment
 * being billed monthly (payment_type = 'monthly' — see
 * EnrollmentService::enrollInPackage()), not one row per invoice. Read-only —
 * every actual invoice/payment action still happens through InvoiceController.
 *
 * See MonthlyBillingScheduleService for how `next_payment_date` is derived.
 */
final class MonthlyInvoiceController extends Controller
{
    public function __construct(private readonly MonthlyBillingScheduleService $schedule) {}

    /** Enrollment statuses that are no longer studying. */
    private const FINISHED = [
        Enrollment::STATUS_COMPLETED,
        Enrollment::STATUS_STOPPED,
        Enrollment::STATUS_DROPPED,
        Enrollment::STATUS_ABANDONED,
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);

        // Only students still studying: one who completed (and didn't go on
        // to a new course), stopped, dropped or abandoned drops off the list.
        // If they come back, they enroll again, e.g. by term.
        $query = $this->schedule->query()->whereNotIn('status', self::FINISHED);

        $enrollments = ApiQuery::for($query, $request)
            ->filterable(['status', 'student_id', 'class_id'])
            ->sortable(['enrolled_at', 'created_at'], default: '-enrolled_at')
            ->paginate();

        $this->schedule->annotate($enrollments);

        return ApiResponse::success(MonthlyInvoiceResource::collection($enrollments));
    }

    /**
     * GET /monthly-invoices/{enrollment}/payments — one student's monthly
     * billing in detail: every monthly invoice for this enrollment (oldest
     * first, cancelled / void ones included and marked), each with its
     * period, due date, total, paid, balance and the payments taken.
     */
    public function payments(Enrollment $enrollment): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $enrollment->load(['student', 'coursePackage', 'schoolClass']);

        $invoices = Invoice::query()
            ->where('payment_type', 'monthly')
            // This enrollment and the earlier courses it carried on from.
            ->whereHas('items', fn ($q) => $q->where('reference_type', Enrollment::class)->whereIn('reference_id', $enrollment->chainIds()))
            ->with(['payments' => fn ($q) => $q->orderBy('payment_date')->orderBy('id')])
            ->orderBy('invoice_date')->orderBy('id')
            ->get();

        // Where the monthly cycle starts: month N is due N-1 months after it.
        // Fills in the due date and period an older first invoice (made at
        // enrollment, before those were set) doesn't have.
        $root = Enrollment::query()->find(last($enrollment->chainIds()));
        $cycleStart = $enrollment->billing_start_on ?? $root?->studyStart();
        $month = 0;
        $rows = $invoices->map(function (Invoice $invoice) use (&$month, $cycleStart) {
            $counted = ! in_array($invoice->status, [InvoiceStatus::CANCELLED, InvoiceStatus::VOID], true);
            $due = $invoice->due_date;
            $from = $invoice->period_from;
            $to = $invoice->period_to;
            if ($counted && $cycleStart !== null && ($due === null || $from === null)) {
                $expected = $cycleStart->copy()->addMonthsNoOverflow($month);
                $due ??= $expected;
                $from ??= $expected;
                $to ??= $expected->copy()->addMonthNoOverflow()->subDay();
            }

            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'month' => $counted ? ++$month : null,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'due_date' => $due?->toDateString(),
                'period_from' => $from?->toDateString(),
                'period_to' => $to?->toDateString(),
                'status' => $invoice->status,
                'currency' => $invoice->currency,
                'total' => (float) $invoice->total,
                'discount' => (float) $invoice->discount,
                'paid' => (float) $invoice->paid_amount,
                'balance' => (float) $invoice->balance,
                'payments' => $invoice->payments->map(fn (Payment $p) => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date?->toDateString(),
                    'amount' => (float) $p->amount,
                    'currency' => $p->currency,
                    'payment_method' => $p->payment_method,
                    'status' => $p->status,
                ])->values(),
            ];
        })->values();

        $counted = $rows->whereNotNull('month');

        return ApiResponse::success([
            'student' => ['id' => $enrollment->student?->id, 'name' => $enrollment->student?->fullName(), 'student_code' => $enrollment->student?->student_code],
            'course' => $enrollment->coursePackage?->name,
            'class' => $enrollment->schoolClass?->name,
            'start_date' => $enrollment->studyStart()?->toDateString(),
            'invoices' => $rows,
            // Per currency, over the invoices that count (not cancelled / void).
            'totals' => $counted->groupBy('currency')->map(fn ($g) => [
                'total' => round((float) $g->sum('total'), 2),
                'paid' => round((float) $g->sum('paid'), 2),
                'balance' => round((float) $g->sum('balance'), 2),
            ]),
        ]);
    }

    /**
     * POST /monthly-invoices/next — "Next invoice" for one or more ticked
     * students: each gets next month's invoice (MonthlyNextInvoiceService).
     * Each student is made on their own, so one that can't be invoiced
     * (no exchange rate, stopped studying …) doesn't stop the others; it is
     * reported back in `failed`.
     */
    public function next(Request $request, MonthlyNextInvoiceService $next): JsonResponse
    {
        $this->authorize('create', Invoice::class);
        $ids = $request->validate([
            'enrollment_ids' => ['required', 'array', 'min:1', 'max:200'],
            'enrollment_ids.*' => ['integer', 'distinct'],
        ])['enrollment_ids'];

        $created = [];
        $failed = [];
        foreach (Enrollment::query()->with(['student', 'coursePackage', 'schoolClass'])->whereKey($ids)->get() as $enrollment) {
            try {
                $invoice = $next->create($enrollment, $request->user());
                $created[] = ['enrollment_id' => $enrollment->id, 'invoice_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number, 'due_date' => $invoice->due_date?->toDateString()];
            } catch (ValidationException $e) {
                $failed[] = ['enrollment_id' => $enrollment->id, 'student' => $enrollment->student?->fullName(), 'message' => collect($e->errors())->flatten()->first()];
            }
        }

        if ($created === []) {
            // Nothing made: say why (the first reason), as a normal form error.
            throw ValidationException::withMessages(['enrollment_ids' => $failed[0]['message'] ?? __('No invoice was created.')]);
        }

        return ApiResponse::success(['created' => $created, 'failed' => $failed], status: Status::HTTP_CREATED);
    }
}
