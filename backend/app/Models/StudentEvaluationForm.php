<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant-owned. Student evaluation > Forms: the questions a round asks the
 * students, each about the school, a teacher, the course or a service
 * (StudentEvaluationQuestion). Once students have answered a round that
 * uses it, its questions can no longer change.
 *
 * @property string $name
 * @property bool $is_active
 */
#[Fillable(['name', 'description', 'is_active', 'created_by'])]
class StudentEvaluationForm extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<StudentEvaluationQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(StudentEvaluationQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<StudentEvaluationRound, $this> */
    public function rounds(): HasMany
    {
        return $this->hasMany(StudentEvaluationRound::class);
    }

    /** Students have answered a round that uses this form. */
    public function hasAnswers(): bool
    {
        return StudentEvaluationResponse::query()
            ->whereIn('student_evaluation_round_id', $this->rounds()->select('id'))
            ->exists();
    }

    public function auditModule(): string
    {
        return 'Student Evaluation';
    }

    public function auditDisplayName(): string
    {
        return 'Evaluation form';
    }
}
