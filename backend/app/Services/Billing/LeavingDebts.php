<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Support\Authorization\ClassAccess;
use App\Support\Authorization\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Money still owed by students who leave. Changing a status never touches an
 * invoice by itself: whoever changes it sees what is unpaid and can choose,
 * per invoice, not to collect the rest (close()). What stays open is on
 * Invoices > Left but still owes (students()).
 */
final class LeavingDebts
{
    /** Left the course. Dropped = cancelled, or moved by an old transfer (see courses()). Suspended students may come back. */
    private const LEFT = [Enrollment::STATUS_ABANDONED, Enrollment::STATUS_STOPPED, Enrollment::STATUS_DROPPED];

    private const LEFT_SCHOOL = [Student::STATUS_WITHDRAWN, Student::STATUS_TRANSFERRED];

    /** Still in the course, or coming back to it. */
    private const OPEN = [Enrollment::STATUS_NOT_STARTED, Enrollment::STATUS_ACTIVE, Enrollment::STATUS_EXAM_READY, Enrollment::STATUS_SUSPENDED];

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly ClassAccess $access,
    ) {}

    /**
     * The rules for `close_invoices`: which unpaid invoices not to collect,
     * each with the balance that was shown. Only for a status that means leaving.
     *
     * @return array<string, list<string>>
     */
    public static function rules(bool $leaving): array
    {
        return [
            'close_invoices' => $leaving ? ['sometimes', 'array', 'max:50'] : ['prohibited'],
            'close_invoices.*.id' => ['required', 'integer', 'distinct'],
            'close_invoices.*.balance' => ['required', 'numeric'],
        ];
    }

    /**
     * The student's unpaid invoices and what each covers. A cover's
     * `enrollment_ids` are the enrollments it pays for that are still open
     * (empty = all ended); null = not a course (a book, an exam fee …).
     *
     * @return list<array<string, mixed>>
     */
    public function unpaid(Student $student): array
    {
        $invoices = $this->owed()->where('student_id', $student->getKey())->orderBy('invoice_date')->orderBy('id')->get();
        $courses = $this->courses($invoices);

        return $invoices->map(fn (Invoice $invoice) => [
            ...$this->brief($invoice),
            'paid_amount' => (float) $invoice->paid_amount,
            'covers' => $invoice->items->map(function (InvoiceItem $item) use ($courses) {
                $covered = $courses($item);

                return [
                    'name' => $covered?->first()?->coursePackage?->name ?? $item->product?->name ?? (string) $item->description,
                    'enrollment_ids' => $covered?->whereIn('status', self::OPEN)->modelKeys(),
                ];
            })->values()->all(),
        ])->values()->all();
    }

    /**
     * Change a status ($change) and stop collecting the chosen invoices, both
     * or neither: Stop payment when something was paid (it stays income),
     * Cancel when nothing was. Refused when an invoice is not what was shown.
     *
     * @template T
     *
     * @param  list<array{id: int|string, balance: int|float|string}>  $chosen
     * @param  \Closure(): T  $change
     * @return T
     */
    public function close(Student $student, array $chosen, ?string $reason, User $actor, \Closure $change): mixed
    {
        abort_if($chosen !== [] && ! $actor->hasPermission(Permissions::INVOICES_CANCEL), 403);

        // Both connections: invoices are the school's, the audit log is central.
        return DB::transaction(fn () => DB::connection('tenant')->transaction(function () use ($student, $chosen, $reason, $actor, $change) {
            foreach ($chosen as $row) {
                $invoice = Invoice::query()->outstanding()->where('student_id', $student->getKey())->lockForUpdate()->find((int) $row['id']);
                if ($invoice === null || abs((float) $invoice->balance - (float) $row['balance']) > 0.004) {
                    throw ValidationException::withMessages(['close_invoices' => __('invoice.leavingChanged')]);
                }

                $why = mb_substr((string) $reason, 0, 500);
                if ((float) $invoice->paid_amount > 0) {
                    $this->invoices->stop($invoice, $why, $actor);
                } else {
                    $this->invoices->cancel($invoice, $why, $actor);
                }
            }

            return $change();
        }));
    }

    /**
     * Invoices > Left but still owes: students with an unpaid invoice for a
     * course they left, or any unpaid invoice once they left the school.
     * The last to leave first.
     *
     * @return list<array<string, mixed>>
     */
    public function students(User $user): array
    {
        $invoices = $this->owed()
            ->whereHas('student', function (Builder $student) use ($user) {
                /** @var Builder<Student> $student */
                $this->access->limitStudents($student, $user);
            })
            ->where(fn (Builder $any) => $any
                ->whereHas('student', fn (Builder $s) => $s->whereIn('status', self::LEFT_SCHOOL))
                ->orWhereHas('items', fn (Builder $item) => $item
                    ->where('reference_type', Enrollment::class)
                    ->whereIn('reference_id', Enrollment::query()->select('id')->whereIn('status', self::LEFT))))
            ->with(['student.guardians', 'student.enrollments'])
            ->orderBy('invoice_date')->orderBy('id')
            ->get();
        $courses = $this->courses($invoices);

        return $invoices->groupBy('student_id')->map(function (Collection $owed) use ($courses) {
            /** @var Student $student */
            $student = $owed->first()->student;
            $leftSchool = in_array($student->status, self::LEFT_SCHOOL, true);
            $leftOf = fn (Invoice $invoice) => $invoice->items->flatMap(fn (InvoiceItem $item) => $courses($item)?->whereIn('status', self::LEFT) ?? []);

            $owed = $owed->filter(fn (Invoice $invoice) => $leftSchool || $leftOf($invoice)->isNotEmpty());
            if ($owed->isEmpty()) {
                return null;
            }
            $left = $owed->flatMap($leftOf)->unique('id')->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'course' => $e->coursePackage?->name,
                'class' => $e->schoolClass?->name,
                'status' => $e->status,
                'date' => ($e->latestStatusChange?->effective_date ?? $e->latestStatusChange?->created_at)?->toDateString(),
                'reason' => $e->latestStatusChange?->reason,
            ])->sortByDesc('date')->values();

            return [
                'id' => $student->id,
                'name' => $student->fullName(),
                'student_code' => $student->student_code,
                'phone' => $student->phone,
                'guardians' => $student->guardians->filter(fn (StudentGuardian $g) => filled($g->phone))
                    ->map(fn (StudentGuardian $g) => ['name' => $g->guardian_name, 'phone' => $g->phone])->values(),
                'status' => $student->status,
                // Still in another course, or back in this one.
                'studying' => ! $leftSchool && $student->enrollments->whereIn('status', self::OPEN)->isNotEmpty(),
                'left' => $left->all(),
                'invoices' => $owed->map($this->brief(...))->values()->all(),
            ];
        })->filter()->sortByDesc(fn (array $row) => $row['left'][0]['date'] ?? '')->values()->all();
    }

    /** @return Builder<Invoice> students' invoices with money still owed (never a company's) */
    private function owed(): Builder
    {
        return Invoice::query()->outstanding()->whereNotNull('student_id')->where('balance', '>', 0.004)
            ->with(['items.product', 'items.reference' => fn (MorphTo $morph) => $morph->morphWith([
                Enrollment::class => ['coursePackage', 'schoolClass', 'latestStatusChange'],
            ])]);
    }

    /**
     * Gives an item's enrollments: the one it was billed for or, when an old
     * transfer dropped that one, the student's others for the same course
     * (see Enrollment::isPaid()). Null when the item is not for a course.
     *
     * @param  Collection<int, Invoice>  $invoices  loaded by owed()
     * @return \Closure(InvoiceItem): (\Illuminate\Database\Eloquent\Collection<int, Enrollment>|null)
     */
    private function courses(Collection $invoices): \Closure
    {
        $dropped = $invoices->flatMap(fn (Invoice $invoice) => $invoice->items->pluck('reference'))
            ->filter(fn ($reference) => $reference instanceof Enrollment && $reference->status === Enrollment::STATUS_DROPPED);
        $others = $dropped->isEmpty() ? collect() : Enrollment::query()
            ->whereIn('student_id', $dropped->pluck('student_id')->unique())
            ->whereNotNull('course_package_id')
            ->where('status', '!=', Enrollment::STATUS_DROPPED)
            ->with(['coursePackage', 'schoolClass', 'latestStatusChange'])
            ->get()
            ->groupBy(fn (Enrollment $e) => "{$e->student_id}:{$e->course_package_id}");

        return function (InvoiceItem $item) use ($others) {
            $billed = $item->reference;
            if (! $billed instanceof Enrollment) {
                return null;
            }
            $now = $billed->status === Enrollment::STATUS_DROPPED ? $others->get("{$billed->student_id}:{$billed->course_package_id}") : null;

            return $billed->newCollection($now?->all() ?? [$billed]);
        };
    }

    /** @return array<string, mixed> */
    private function brief(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'currency' => $invoice->currency,
            'balance' => (float) $invoice->balance,
        ];
    }
}
