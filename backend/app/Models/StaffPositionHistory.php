<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One position a Staff member held, from `start_date` to `end_date` (null:
 * the one they hold now). Written by StaffPositionService only.
 *
 * @property int $staff_id
 * @property int $position_id
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 */
#[Fillable(['staff_id', 'position_id', 'start_date', 'end_date', 'note', 'changed_by'])]
class StaffPositionHistory extends Model
{
    protected $connection = 'tenant';

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
