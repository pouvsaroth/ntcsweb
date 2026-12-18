<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. Invoices > Monthly students: one course a monthly-paying
 * enrollment studies, from `start_date` to `end_date` (null = still studying
 * it). The payment stays on the enrollment; this only records what is being
 * studied, and gives "Send to Exam" its book (ExamApplicationService).
 * Periods of one enrollment never overlap (MonthlyStudentController).
 *
 * @property int $enrollment_id
 * @property int $course_package_id
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 */
#[Fillable(['enrollment_id', 'course_package_id', 'start_date', 'end_date', 'note', 'created_by'])]
class EnrollmentCourseAssignment extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<CoursePackage, $this> */
    public function coursePackage(): BelongsTo
    {
        return $this->belongsTo(CoursePackage::class)->withTrashed();
    }

    /** Studied on this day: started, and not ended before it. */
    public function covers(string $date): bool
    {
        return $this->start_date->toDateString() <= $date
            && ($this->end_date === null || $this->end_date->toDateString() >= $date);
    }

    public function auditModule(): string
    {
        return 'Enrollments';
    }

    public function auditDisplayName(): string
    {
        return 'Monthly student course';
    }
}
