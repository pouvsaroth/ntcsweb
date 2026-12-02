<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. Political Party > Party Structure: one HRM staff member in a
 * box (per branch for a box that repeats per branch) — see the migration's
 * docblock and PartyUnitMemberController.
 *
 * @property int $party_unit_id
 * @property int|null $party_branch_id
 * @property int $staff_id
 * @property string $role
 * @property Carbon|null $started_on
 * @property Carbon|null $ended_on
 */
#[Fillable(['party_unit_id', 'party_branch_id', 'staff_id', 'role', 'title', 'started_on', 'ended_on', 'sort_order', 'remark'])]
class PartyUnitMember extends Model
{
    use Auditable;

    /** In this order on the chart. */
    public const ROLES = ['head', 'deputy', 'member'];

    protected $connection = 'tenant';

    protected $attributes = [
        'role' => 'member',
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'party_unit_id' => 'integer',
            'party_branch_id' => 'integer',
            'staff_id' => 'integer',
            'started_on' => 'date',
            'ended_on' => 'date',
            'sort_order' => 'integer',
        ];
    }

    /** No end date, or one not passed yet. */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', Carbon::today()->toDateString()));
    }

    public function isCurrent(): bool
    {
        return $this->ended_on === null || $this->ended_on->gte(Carbon::today());
    }

    /** @return BelongsTo<PartyUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(PartyUnit::class, 'party_unit_id');
    }

    /** @return BelongsTo<PartyBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(PartyBranch::class, 'party_branch_id');
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }
}
