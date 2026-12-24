<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned. One answer of a student evaluation response: one question
 * about one target (`target_id`: staff id, course package id or service
 * id; null for the school). `class_id`: the class the teacher or course was
 * rated for.
 *
 * @property int $student_evaluation_response_id
 * @property int $student_evaluation_question_id
 * @property string $target
 * @property int|null $target_id
 * @property int|null $rating
 * @property string|null $choice
 * @property string|null $text
 */
#[Fillable(['student_evaluation_response_id', 'student_evaluation_question_id', 'target', 'target_id', 'class_id', 'rating', 'choice', 'text'])]
class StudentEvaluationAnswer extends Model
{
    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['rating' => 'integer', 'target_id' => 'integer', 'class_id' => 'integer'];
    }

    /** @return BelongsTo<StudentEvaluationResponse, $this> */
    public function response(): BelongsTo
    {
        return $this->belongsTo(StudentEvaluationResponse::class, 'student_evaluation_response_id');
    }

    /** @return BelongsTo<StudentEvaluationQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(StudentEvaluationQuestion::class, 'student_evaluation_question_id');
    }
}
