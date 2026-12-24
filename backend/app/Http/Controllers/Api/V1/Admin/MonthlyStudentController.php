<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CoursePackage;
use App\Models\Enrollment;
use App\Models\ExamApplication;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Academic\EnrollmentService;
use App\Support\Authorization\ClassAccess;
use App\Support\Authorization\Permissions;
use App\Support\Billing\InvoiceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Monthly students going on to a new course: after Not Exam or a score, or
 * straight from Invoices > Monthly Invoice ("New course"), a student who pays
 * by month can carry on in the same class as a new enrollment with its own
 * Enrollment Code. Changing needs enrollments.update.
 */
final class MonthlyStudentController extends Controller
{
    /** Invoice payment types that mean "pays by month". */
    public const MONTHLY_TYPES = ['monthly', 'monthly_online'];

    public function __construct(private readonly ClassAccess $access) {}

    private function authorizeChange(User $user, Enrollment $enrollment): void
    {
        abort_unless($user->hasPermission(Permissions::ENROLLMENTS_UPDATE), 403);
        abort_unless($this->access->canSeeStudent($user, $enrollment->student), 403);
    }

    /**
     * Pays by month: a monthly invoice on this enrollment, or the monthly
     * billing carried on from an earlier course (billing_months_before).
     *
     * @param  Builder<Enrollment>  $q
     */
    private function whereMonthly(Builder $q): void
    {
        $q->whereHas('invoiceItems.invoice', fn (Builder $i) => $i
            ->whereIn('payment_type', self::MONTHLY_TYPES)
            ->whereNotIn('status', [InvoiceStatus::CANCELLED, InvoiceStatus::VOID]))
            ->orWhere('billing_months_before', '>', 0);
    }

    /**
     * GET /monthly-students/continuable?enrollment_ids[]=… (or
     * exam_application_ids[]=…, from Grades) — of these
     * enrollments (just scored, or marked Not Exam), the ones of students
     * who pay by month and could go on to a new course in the same class,
     * each with the courses of its class's program to choose from.
     */
    public function continuable(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $data = $request->validate([
            'enrollment_ids' => ['required_without:exam_application_ids', 'array', 'max:500'],
            'enrollment_ids.*' => ['integer'],
            'exam_application_ids' => ['required_without:enrollment_ids', 'array', 'max:500'],
            'exam_application_ids.*' => ['integer'],
        ]);
        $ids = [
            ...($data['enrollment_ids'] ?? []),
            ...ExamApplication::query()->whereKey($data['exam_application_ids'] ?? [])->whereNotNull('enrollment_id')->pluck('enrollment_id')->all(),
        ];
        $user = $request->user();
        if (! $user->hasPermission(Permissions::ENROLLMENTS_UPDATE)) {
            return ApiResponse::success([]);
        }

        $rows = Enrollment::query()
            ->whereKey($ids)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_EXAM_READY, Enrollment::STATUS_COMPLETED])
            ->where(fn (Builder $q) => $this->whereMonthly($q))
            ->whereDoesntHave('continuation')
            ->with(['student', 'schoolClass', 'coursePackage'])
            ->get()
            ->filter(fn (Enrollment $e) => $this->access->canSeeStudent($user, $e->student));

        $programs = $rows->pluck('schoolClass.academic_program_id')->filter()->unique()->all();
        $courses = CoursePackage::query()->where('is_active', true)->whereIn('academic_program_id', $programs)
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'academic_program_id'])->groupBy('academic_program_id');

        return ApiResponse::success($rows->map(fn (Enrollment $e) => [
            'enrollment_id' => $e->id,
            'enrollments_code' => $e->enrollments_code,
            'student' => ['id' => $e->student->id, 'name' => $e->student->fullName(), 'student_code' => $e->student->student_code],
            'course' => $e->coursePackage?->name,
            'course_package_id' => $e->course_package_id,
            'class' => $e->schoolClass?->name,
            'courses' => ($courses[$e->schoolClass?->academic_program_id] ?? collect())->map(fn (CoursePackage $p) => ['id' => $p->id, 'name' => $p->name])->values(),
        ])->values());
    }

    /**
     * POST /monthly-students/continue — "Studying": each student goes on to
     * a new course in the same class, as a new enrollment with its own
     * Enrollment Code (EnrollmentService::continueMonthly()).
     */
    public function continue(Request $request, EnrollmentService $enrollments): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.enrollment_id' => ['required', 'integer', 'distinct', Rule::exists('tenant.enrollments', 'id')],
            'items.*.course_package_id' => ['required', 'integer', Rule::exists('tenant.course_packages', 'id')],
            'items.*.start_on' => ['required', 'date'],
        ]);

        // All or none: one student who can't go on stops the whole save.
        $made = DB::connection('tenant')->transaction(function () use ($data, $request, $enrollments) {
            $made = [];
            foreach ($data['items'] as $i => $item) {
                $old = Enrollment::query()->with('student')->findOrFail($item['enrollment_id']);
                $this->authorizeChange($request->user(), $old);
                try {
                    $new = $enrollments->continueMonthly($old, (int) $item['course_package_id'], $item['start_on'], $request->user());
                } catch (ValidationException $e) {
                    // Say which student it was about.
                    throw ValidationException::withMessages(["items.{$i}" => $old->student?->fullName().': '.collect($e->errors())->flatten()->first()]);
                }
                $made[] = ['enrollment_id' => $new->id, 'enrollments_code' => $new->enrollments_code, 'continues_enrollment_id' => $old->id, 'course' => $new->coursePackage?->name];
            }

            return $made;
        });

        return ApiResponse::created($made);
    }
}
