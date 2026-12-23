<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. Examination > Pre Certificate: a certificate for a student
 * with its details typed by hand (not from Exams / Grades), printed on the
 * certificate designs like Examination > Certificate.
 *
 * @property int $student_id
 * @property Carbon $exam_date
 * @property string $mention
 * @property Carbon|null $temporary_issued_date
 * @property Carbon|null $issued_date
 */
#[Fillable([
    'student_id', 'book_id', 'course', 'exam_date', 'mention', 'score', 'academic_year_id', 'file_code', 'note',
    'temporary_issued_date', 'issued_date', 'issued_remark', 'created_by', 'issued_by',
])]
class PreCertificate extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'temporary_issued_date' => 'date',
            'issued_date' => 'date',
            'score' => 'decimal:2',
        ];
    }

    public function auditModule(): string
    {
        return 'Exam Applications';
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class)->withTrashed();
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class)->withTrashed();
    }
}
