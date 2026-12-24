<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. One student's answers to one evaluation round, sent once.
 * Not audited: who answered what is only shown to roles allowed to see
 * names (student-evaluations.view-names), never to teachers.
 *
 * @property int $student_evaluation_round_id
 * @property int $student_id
 * @property Carbon $submitted_at
 */
#[Fillable(['student_evaluation_round_id', 'student_id', 'submitted_at'])]
class StudentEvaluationResponse extends Model
{
    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<StudentEvaluationRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(StudentEvaluationRound::class, 'student_evaluation_round_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return HasMany<StudentEvaluationAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(StudentEvaluationAnswer::class);
    }
}
