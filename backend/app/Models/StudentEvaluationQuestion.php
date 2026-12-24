<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned. One question of a student evaluation form, about one
 * target: the school (asked once), each of the student's teachers, each of
 * their courses, or each service. Rated 1–5, one choice of `options`, or
 * answered in words. Saved with its form (StudentEvaluationFormController).
 *
 * @property int $student_evaluation_form_id
 * @property string $target
 * @property string $type
 * @property list<string>|null $options
 * @property bool $is_required
 */
#[Fillable(['student_evaluation_form_id', 'target', 'section', 'question', 'type', 'options', 'is_required', 'sort_order'])]
class StudentEvaluationQuestion extends Model
{
    public const TARGET_SCHOOL = 'school';

    public const TARGET_TEACHER = 'teacher';

    public const TARGET_COURSE = 'course';

    public const TARGET_SERVICE = 'service';

    /** In the order students answer them. */
    public const TARGETS = [self::TARGET_SCHOOL, self::TARGET_TEACHER, self::TARGET_COURSE, self::TARGET_SERVICE];

    public const TYPE_RATING = 'rating';

    public const TYPE_CHOICE = 'choice';

    public const TYPE_TEXT = 'text';

    public const TYPES = [self::TYPE_RATING, self::TYPE_CHOICE, self::TYPE_TEXT];

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return BelongsTo<StudentEvaluationForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(StudentEvaluationForm::class, 'student_evaluation_form_id');
    }
}
