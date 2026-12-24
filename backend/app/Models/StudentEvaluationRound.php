<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. Student evaluation > Rounds: one form open to students from
 * `opens_on` to `closes_on` (both days included). `all_classes`: every
 * student studying now; otherwise the students of the chosen classes,
 * including those who just finished them. Each student answers once.
 *
 * @property string $name
 * @property int $student_evaluation_form_id
 * @property Carbon $opens_on
 * @property Carbon $closes_on
 * @property bool $all_classes
 */
#[Fillable(['name', 'student_evaluation_form_id', 'opens_on', 'closes_on', 'all_classes', 'note', 'created_by'])]
class StudentEvaluationRound extends Model
{
    use Auditable;

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $connection = 'tenant';

    protected $attributes = ['all_classes' => true];

    protected function casts(): array
    {
        return ['opens_on' => 'date', 'closes_on' => 'date', 'all_classes' => 'boolean'];
    }

    /** @return BelongsTo<StudentEvaluationForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(StudentEvaluationForm::class, 'student_evaluation_form_id');
    }

    /** @return BelongsToMany<SchoolClass, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'student_evaluation_round_classes', 'student_evaluation_round_id', 'class_id');
    }

    /** @return HasMany<StudentEvaluationResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(StudentEvaluationResponse::class);
    }

    /** upcoming, open or closed on this day ('Y-m-d'). */
    public function statusOn(string $today): string
    {
        return match (true) {
            $today < $this->opens_on->toDateString() => self::STATUS_UPCOMING,
            $today > $this->closes_on->toDateString() => self::STATUS_CLOSED,
            default => self::STATUS_OPEN,
        };
    }

    public function auditModule(): string
    {
        return 'Student Evaluation';
    }

    public function auditDisplayName(): string
    {
        return 'Evaluation round';
    }
}
