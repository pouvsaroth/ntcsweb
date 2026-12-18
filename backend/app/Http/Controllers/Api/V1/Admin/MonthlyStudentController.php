<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CoursePackage;
use App\Models\Enrollment;
use App\Models\EnrollmentCourseAssignment;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\User;
use App\Support\Authorization\ClassAccess;
use App\Support\Authorization\Permissions;
use App\Support\Billing\InvoiceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Invoices > Monthly students: every studying student who pays by month,
 * and the courses they study on that one monthly payment, each with a start
 * and end date (e.g. MS Word for two weeks, then Excel). See
 * EnrollmentCourseAssignment. Seeing the list needs invoices.view; adding,
 * changing or removing a course needs enrollments.update.
 */
final class MonthlyStudentController extends Controller
{
    /** Invoice payment types that mean "pays by month". */
    public const MONTHLY_TYPES = ['monthly', 'monthly_online'];

    public function __construct(private readonly ClassAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $user = $request->user();
        $today = now()->toDateString();

        $enrollments = Enrollment::query()
            ->active()
            ->whereHas('invoiceItems.invoice', fn (Builder $q) => $q
                ->whereIn('payment_type', self::MONTHLY_TYPES)
                ->whereNotIn('status', [InvoiceStatus::CANCELLED, InvoiceStatus::VOID]))
            ->whereHas('student', function (Builder $student) use ($user) {
                /** @var Builder<Student> $student */
                $this->access->limitStudents($student, $user);
            })
            ->with([
                'student:id,student_code,first_name,last_name,phone',
                'schoolClass:id,name',
                'coursePackage:id,name',
                'courseAssignments' => fn ($q) => $q->with('coursePackage:id,name')->orderBy('start_date')->orderBy('id'),
            ])
            ->get();

        $rows = $enrollments->map(function (Enrollment $e) use ($today) {
            $current = $e->courseAssignments->filter(fn (EnrollmentCourseAssignment $a) => $a->covers($today))->sortByDesc('start_date')->first();

            return [
                'enrollment_id' => $e->id,
                'student' => [
                    'id' => $e->student->id,
                    'student_code' => $e->student->student_code,
                    'name' => $e->student->fullName(),
                    'phone' => $e->student->phone,
                ],
                'course' => $e->coursePackage?->name,
                'class' => $e->schoolClass?->name,
                'study_start' => $e->studyStart()?->toDateString(),
                'current_assignment_id' => $current?->id,
                'assignments' => $e->courseAssignments->map(fn (EnrollmentCourseAssignment $a) => $this->assignment($a))->values(),
            ];
        })->sortBy(fn (array $r) => [$r['current_assignment_id'] === null ? 0 : 1, $r['student']['name']])->values();

        $courses = CoursePackage::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
            ->map(fn (CoursePackage $p) => ['id' => $p->id, 'name' => $p->name]);

        return ApiResponse::success($rows, meta: [
            'total' => $rows->count(),
            'without_course' => $rows->whereNull('current_assignment_id')->count(),
            'courses' => $courses,
        ]);
    }

    /** POST /monthly-students/{enrollment}/courses */
    public function store(Request $request, Enrollment $enrollment): JsonResponse
    {
        $this->authorizeChange($request->user(), $enrollment);

        if ($enrollment->status !== Enrollment::STATUS_ACTIVE || ! $this->paysMonthly($enrollment)) {
            throw ValidationException::withMessages(['enrollment_id' => __('Only a studying student who pays by month can be given courses here.')]);
        }

        $data = $this->validated($request);
        $this->ensureNoOverlap($enrollment, $data, null);

        $assignment = $enrollment->courseAssignments()->create([...$data, 'created_by' => $request->user()->id]);

        return ApiResponse::created($this->assignment($assignment->load('coursePackage:id,name')));
    }

    /** PUT /monthly-student-courses/{assignment} */
    public function update(Request $request, EnrollmentCourseAssignment $assignment): JsonResponse
    {
        $this->authorizeChange($request->user(), $assignment->enrollment);

        $data = $this->validated($request);
        $this->ensureNoOverlap($assignment->enrollment, $data, $assignment->id);
        $assignment->update($data);

        return ApiResponse::success($this->assignment($assignment->fresh()->load('coursePackage:id,name')));
    }

    /** DELETE /monthly-student-courses/{assignment} */
    public function destroy(Request $request, EnrollmentCourseAssignment $assignment): JsonResponse
    {
        $this->authorizeChange($request->user(), $assignment->enrollment);
        $assignment->delete();

        return ApiResponse::success(null);
    }

    private function authorizeChange(User $user, Enrollment $enrollment): void
    {
        abort_unless($user->hasPermission(Permissions::ENROLLMENTS_UPDATE), 403);
        abort_unless($this->access->canSeeStudent($user, $enrollment->student), 403);
    }

    private function paysMonthly(Enrollment $enrollment): bool
    {
        return $enrollment->invoiceItems()->whereHas('invoice', fn (Builder $q) => $q
            ->whereIn('payment_type', self::MONTHLY_TYPES)
            ->whereNotIn('status', [InvoiceStatus::CANCELLED, InvoiceStatus::VOID]))->exists();
    }

    /** @return array{course_package_id:int, start_date:string, end_date:?string, note:?string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'course_package_id' => ['required', 'integer', Rule::exists('tenant.course_packages', 'id')->whereNull('deleted_at')],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return [
            'course_package_id' => (int) $data['course_package_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? null,
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
        ];
    }

    /**
     * One course at a time: a period may not overlap another of the same
     * enrollment (an open end counts as "until further notice").
     *
     * @param  array{start_date:string, end_date:?string}  $data
     */
    private function ensureNoOverlap(Enrollment $enrollment, array $data, ?int $ignoreId): void
    {
        $clash = $enrollment->courseAssignments()
            ->with('coursePackage:id,name')
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $data['start_date']))
            ->when($data['end_date'] !== null, fn ($q) => $q->whereDate('start_date', '<=', $data['end_date']))
            ->orderBy('start_date')
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['start_date' => __('These dates overlap :course (:from – :to). End that course first or pick other dates.', [
                'course' => $clash->coursePackage?->name ?? '—',
                'from' => $clash->start_date->format('d-m-Y'),
                'to' => $clash->end_date?->format('d-m-Y') ?? __('no end date'),
            ])]);
        }
    }

    /** @return array<string, mixed> */
    private function assignment(EnrollmentCourseAssignment $a): array
    {
        return [
            'id' => $a->id,
            'course_package' => $a->coursePackage !== null ? ['id' => $a->coursePackage->id, 'name' => $a->coursePackage->name] : null,
            'start_date' => $a->start_date->toDateString(),
            'end_date' => $a->end_date?->toDateString(),
            'note' => $a->note,
        ];
    }
}
