<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant-owned. Political Party > Party Structure: one box of the party's
 * chart — see the migration's docblock and PartyUnitController.
 *
 * @property int|null $parent_id
 * @property string $name_km
 * @property string|null $name_en
 * @property string $kind
 * @property string $placement
 * @property bool $per_branch
 * @property int $sort_order
 */
#[Fillable(['parent_id', 'name_km', 'name_en', 'kind', 'placement', 'per_branch', 'sort_order', 'remark'])]
class PartyUnit extends Model
{
    use Auditable;

    /** A post held by one person (President), a body (Congress, a council or committee), a department, or a working group. */
    public const KINDS = ['person', 'body', 'department', 'group'];

    /** Drawn under its parent, or beside it on the same line. */
    public const PLACEMENTS = ['below', 'side'];

    protected $connection = 'tenant';

    protected $attributes = [
        'placement' => 'below',
        'per_branch' => false,
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'per_branch' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<PartyUnit, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<PartyUnit, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<PartyUnitMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(PartyUnitMember::class);
    }

    /** This box or one above it is per branch: it repeats for every party branch. */
    public function isInBranch(): bool
    {
        $parents = PartyUnit::query()->pluck('parent_id', 'id');
        $flags = PartyUnit::query()->pluck('per_branch', 'id');
        $seen = [];
        for ($id = $this->id; $id !== null && ! isset($seen[$id]); $id = $parents[$id] ?? null) {
            $seen[$id] = true;
            if ($flags[$id] ?? false) {
                return true;
            }
        }

        return false;
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }

    public function auditDisplayName(): string
    {
        return $this->name_km;
    }
}
